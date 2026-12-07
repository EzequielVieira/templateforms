<?php

namespace GlpiPlugin\Templateforms;

use CommonDBChild;
use CommonGLPI;
use CommonITILActor;
use Glpi\Application\View\TemplateRenderer;
use InvalidArgumentException;
use Log;
use Session;
use Ticket;

/**
 * Formulário anexado a um chamado. É uma cópia: editar o modelo depois não altera
 * os chamados que já existem.
 */
class TicketForm extends CommonDBChild
{
    public static $itemtype        = Ticket::class;
    public static $items_id        = 'tickets_id';
    public static $logs_for_parent = false;

    public static function getTypeName($nb = 0)
    {
        return _n('Form', 'Forms', $nb, 'templateforms');
    }

    public static function getIcon()
    {
        return 'ti ti-forms';
    }

    public static function getForTicket(int $tickets_id): ?self
    {
        $form = new self();
        return $tickets_id > 0 && $form->getFromDBByCrit(['tickets_id' => $tickets_id]) ? $form : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function getAnswers(): array
    {
        global $DB;

        return array_values(iterator_to_array($DB->request([
            'FROM'  => Answer::getTable(),
            'WHERE' => ['plugin_templateforms_ticketforms_id' => $this->getID()],
            'ORDER' => ['rank ASC', 'id ASC'],
        ])));
    }

    /** @return string[] textos das perguntas obrigatórias ainda sem resposta */
    public function getPendingMandatory(): array
    {
        $pending = array_filter(
            $this->getAnswers(),
            static fn(array $row): bool => $row['is_mandatory'] && $row['value'] === null
        );
        return array_values(array_column($pending, 'name'));
    }

    /**
     * Pode responder quem pode atuar no chamado: direito de atualizar chamados ou
     * atribuição direta/por grupo. Chamado solucionado ou fechado fica somente leitura.
     */
    public static function canAnswer(Ticket $ticket): bool
    {
        if (
            Session::getCurrentInterface() !== 'central'
            || !$ticket->can($ticket->getID(), READ)
            || $ticket->isDeleted()
            || $ticket->isSolved(true)
        ) {
            return false;
        }
        return Session::haveRight(Ticket::$rightname, UPDATE)
            || $ticket->isUser(CommonITILActor::ASSIGN, Session::getLoginUserID())
            || $ticket->haveAGroup(CommonITILActor::ASSIGN, $_SESSION['glpigroups'] ?? []);
    }

    /**
     * Grava as respostas enviadas. Valores inválidos não são gravados e são devolvidos.
     *
     * @param array<int|string, mixed> $values id da resposta => valor
     * @return array{saved: int, invalid: string[]}
     */
    public function saveAnswers(array $values): array
    {
        $saved   = 0;
        $invalid = [];

        foreach ($this->getAnswers() as $row) {
            $value = $values[$row['id']] ?? null;
            if (!is_string($value)) {
                continue;
            }

            try {
                $new = QuestionType::from($row['type'])->normalize($value, Question::decodeOptions($row['options']));
            } catch (InvalidArgumentException) {
                $invalid[] = $row['name'];
                continue;
            }
            if ($new === $row['value']) {
                continue;
            }

            $updated = (new Answer())->update([
                'id'          => $row['id'],
                'value'       => $new,
                'users_id'    => (int) Session::getLoginUserID(),
                'date_answer' => $_SESSION['glpi_currenttime'],
            ]);
            if (!$updated) {
                $invalid[] = $row['name'];
                continue;
            }
            $saved++;
            $this->logChange($row, $new);
        }

        return ['saved' => $saved, 'invalid' => $invalid];
    }

    /** @param array<string, mixed> $row */
    private function logChange(array $row, ?string $new): void
    {
        $format = static fn(?string $value): string => match (true) {
            $row['type'] === QuestionType::Checkbox->value => $value === null ? __('No') : __('Yes'),
            $value === null                                => '-',
            default                                        => mb_strimwidth($value, 0, 70, '…'),
        };
        $message = sprintf(
            __('Form: %1$s: %2$s → %3$s', 'templateforms'),
            mb_strimwidth($row['name'], 0, 80, '…'),
            $format($row['value']),
            $format($new)
        );
        Log::history(
            $this->fields['tickets_id'],
            Ticket::class,
            [0, '', $message],
            '',
            Log::HISTORY_LOG_SIMPLE_MESSAGE
        );
    }

    /**
     * Hook: chamado criado (manualmente, por API ou pela recorrência).
     */
    public static function onTicketAdded(Ticket $ticket): void
    {
        $templates_id = (int) ($ticket->fields['tickettemplates_id'] ?? 0);
        if ($templates_id <= 0) {
            return;
        }

        $settings  = TemplateForm::getSettings($templates_id);
        $questions = Question::getForTemplate($templates_id);
        if (!$settings['is_active'] || $questions === []) {
            return;
        }

        $forms_id = (new self())->add([
            'tickets_id'  => $ticket->getID(),
            'is_blocking' => (int) $settings['is_blocking'],
        ]);
        if (!$forms_id) {
            trigger_error("Template form not attached to ticket {$ticket->getID()}", E_USER_WARNING);
            return;
        }

        foreach ($questions as $question) {
            (new Answer())->add([
                'plugin_templateforms_ticketforms_id' => $forms_id,
                'name'         => $question['name'],
                'description'  => $question['description'],
                'type'         => $question['type'],
                'options'      => $question['options'],
                'is_mandatory' => $question['is_mandatory'],
                'rank'         => $question['rank'],
            ]);
        }
    }

    public static function onTicketPurged(Ticket $ticket): void
    {
        $form = self::getForTicket((int) $ticket->getID());
        if ($form !== null) {
            (new Answer())->deleteByCriteria(['plugin_templateforms_ticketforms_id' => $form->getID()], true, false);
            $form->delete(['id' => $form->getID()], true, false);
        }
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof Ticket || Session::getCurrentInterface() !== 'central') {
            return '';
        }
        $form = self::getForTicket((int) $item->getID());
        if ($form === null) {
            return '';
        }
        $answers  = $form->getAnswers();
        $answered = count(array_filter($answers, static fn(array $row): bool => $row['value'] !== null));
        return self::createTabEntry(self::getTypeName(1), $answered, $item::class, self::getIcon(), count($answers));
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof Ticket || Session::getCurrentInterface() !== 'central') {
            return false;
        }
        $form = self::getForTicket((int) $item->getID());
        if ($form === null) {
            return false;
        }

        TemplateRenderer::getInstance()->display('@templateforms/ticket_tab.html.twig', [
            'form'       => $form,
            'answers'    => array_map(static function (array $row): array {
                $row['options_list'] = Question::decodeOptions($row['options']);
                $row['user_name']    = $row['users_id'] > 0 ? getUserName($row['users_id']) : '';
                return $row;
            }, $form->getAnswers()),
            'pending'    => count($form->getPendingMandatory()),
            'can_answer' => self::canAnswer($item),
            'form_url'   => self::getFormURL(),
        ]);
        return true;
    }

    /**
     * Hook: aviso no topo do painel lateral do chamado.
     *
     * @param array{item?: mixed} $params
     */
    public static function showPendingNotice(array $params): void
    {
        $ticket = $params['item'] ?? null;
        if (
            !$ticket instanceof Ticket
            || $ticket->isNewItem()
            || $ticket->isSolved(true)
            || Session::getCurrentInterface() !== 'central'
        ) {
            return;
        }
        $form    = self::getForTicket((int) $ticket->getID());
        $pending = $form === null ? 0 : count($form->getPendingMandatory());
        if ($pending > 0) {
            TemplateRenderer::getInstance()->display('@templateforms/pending_notice.html.twig', [
                'pending' => $pending,
                'tab_url' => self::getTabUrl((int) $ticket->getID()),
            ]);
        }
    }

    public static function getTabUrl(int $tickets_id): string
    {
        return Ticket::getFormURLWithID($tickets_id) . '&forcetab=' . rawurlencode(self::class . '$1');
    }
}
