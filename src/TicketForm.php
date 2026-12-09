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

    private const MAX_NOTE = 10000;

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

    /** @return array<string, mixed>|null resposta deste formulário */
    public function getAnswer(int $answers_id): ?array
    {
        foreach ($this->getAnswers() as $row) {
            if ((int) $row['id'] === $answers_id) {
                return $row;
            }
        }
        return null;
    }

    /**
     * Pendências que impedem a solução: pergunta obrigatória sem resposta ou foto exigida
     * que não foi enviada.
     *
     * @return string[]
     */
    public function getPendingMandatory(): array
    {
        $photos  = null;
        $pending = [];
        foreach ($this->getAnswers() as $row) {
            if ($row['is_mandatory'] && $row['value'] === null) {
                $pending[] = $row['name'];
            } elseif ((int) ($row['photos'] ?? 0) === Answer::PHOTOS_REQUIRED) {
                $photos ??= Photos::forForm($this);
                if (($photos[(int) $row['id']] ?? []) === []) {
                    $pending[] = sprintf(__('%s (photo)', 'templateforms'), $row['name']);
                }
            }
        }
        return $pending;
    }

    /** @return string[] perguntas com resposta não conforme */
    public function getNonConformities(): array
    {
        return array_values(array_column(
            array_filter($this->getAnswers(), [Answer::class, 'isNonConform']),
            'name'
        ));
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

    /** Enviar foto: além de responder, o perfil precisa poder anexar documentos ao chamado. */
    public static function canAttach(Ticket $ticket): bool
    {
        return self::canAnswer($ticket) && $ticket->canAddItem('Document');
    }

    /**
     * Tirar uma foto: quem a enviou ou quem pode alterar qualquer chamado.
     *
     * @param array{users_id: int} $photo
     */
    public static function canRemovePhoto(Ticket $ticket, array $photo): bool
    {
        return self::canAnswer($ticket)
            && ($photo['users_id'] === (int) Session::getLoginUserID() || Session::haveRight(Ticket::$rightname, UPDATE));
    }

    /**
     * Grava as respostas e observações enviadas. Valores inválidos não são gravados e
     * são devolvidos.
     *
     * @param array<int|string, mixed> $values id da resposta => valor
     * @param array<int|string, mixed> $notes  id da resposta => observação
     * @return array{saved: int, invalid: string[]}
     */
    public function saveAnswers(array $values, array $notes = []): array
    {
        $saved   = 0;
        $invalid = [];

        foreach ($this->getAnswers() as $row) {
            $changes = [];

            $value = $values[$row['id']] ?? null;
            if (is_string($value)) {
                try {
                    $new = QuestionType::from($row['type'])->normalize($value, Question::decodeOptions($row['options']));
                } catch (InvalidArgumentException) {
                    $invalid[] = $row['name'];
                    continue;
                }
                if ($new !== $row['value']) {
                    $changes['value'] = $new;
                }
            }

            $note = $notes[$row['id']] ?? null;
            if (is_string($note) && ($row['allow_note'] ?? 1)) {
                $note = trim(str_replace("\r\n", "\n", $note));
                $note = $note === '' ? null : mb_substr($note, 0, self::MAX_NOTE);
                if ($note !== $row['note']) {
                    $changes['note'] = $note;
                }
            }

            if ($changes === []) {
                continue;
            }
            $updated = (new Answer())->update(['id' => $row['id']] + $changes + [
                'users_id'    => (int) Session::getLoginUserID(),
                'date_answer' => $_SESSION['glpi_currenttime'],
            ]);
            if (!$updated) {
                $invalid[] = $row['name'];
                continue;
            }
            $saved++;
            if (array_key_exists('value', $changes)) {
                $this->logChange($row, $changes['value']);
            }
            if (array_key_exists('note', $changes)) {
                $this->logNote($row, $changes['note']);
            }
        }

        return ['saved' => $saved, 'invalid' => $invalid];
    }

    /**
     * Anexa fotos a uma resposta. Os arquivos já devem estar em GLPI_TMP_DIR.
     *
     * @param array{_filename?: string[], _prefix_filename?: string[]} $upload
     *
     * @throws InvalidArgumentException se a pergunta não aceita fotos
     */
    public function addPhotos(int $answers_id, array $upload): int
    {
        $answer = $this->getAnswer($answers_id);
        if ($answer === null || (int) ($answer['photos'] ?? 0) === Answer::PHOTOS_NONE) {
            throw new InvalidArgumentException(__('This question does not accept photos.', 'templateforms'));
        }
        return Photos::add($this, $answer, $upload);
    }

    public function removePhoto(int $answers_id, int $documents_id): bool
    {
        $answer = $this->getAnswer($answers_id);
        return $answer !== null && Photos::remove($this, $answer, $documents_id);
    }

    /** @param array<string, mixed> $row */
    private function logChange(array $row, ?string $new): void
    {
        $format = static fn(?string $value): string => $value === null && $row['type'] !== QuestionType::Checkbox->value
            ? '-'
            : mb_strimwidth(Answer::displayValue(['value' => $value] + $row), 0, 70, '…');
        $this->log(sprintf(
            __('Form: %1$s: %2$s → %3$s', 'templateforms'),
            mb_strimwidth($row['name'], 0, 80, '…'),
            $format($row['value']),
            $format($new)
        ));
    }

    /** @param array<string, mixed> $row */
    private function logNote(array $row, ?string $new): void
    {
        $this->log(sprintf(
            __('Form: %1$s: note: %2$s', 'templateforms'),
            mb_strimwidth($row['name'], 0, 80, '…'),
            $new === null ? '-' : mb_strimwidth(str_replace("\n", ' ', $new), 0, 90, '…')
        ));
    }

    /** @param array<string, mixed> $row */
    public function logPhotos(array $row, int $count, bool $added): void
    {
        $this->log(sprintf(
            $added
                ? _n('Form: %1$s: %2$d photo added', 'Form: %1$s: %2$d photos added', $count, 'templateforms')
                : _n('Form: %1$s: %2$d photo removed', 'Form: %1$s: %2$d photos removed', $count, 'templateforms'),
            mb_strimwidth($row['name'], 0, 80, '…'),
            $count
        ));
    }

    private function log(string $message): void
    {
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
            // Até o GLPI 11.0.6 o modelo só fica gravado no chamado aberto pela tela; aberto
            // por coletor de e-mail, API ou outro plugin, vale o da categoria, como nas versões novas.
            $template     = $ticket->getITILTemplateToUse(
                0,
                (int) $ticket->fields['type'],
                (int) $ticket->fields['itilcategories_id'],
                (int) $ticket->fields['entities_id']
            );
            $templates_id = $template ? (int) $template->getID() : 0;
        }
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
            (new Answer())->add(
                ['plugin_templateforms_ticketforms_id' => $forms_id, 'rank' => $question['rank']]
                + array_intersect_key($question, array_flip(Question::COPIED_FIELDS))
            );
        }
    }

    public static function onTicketPurged(Ticket $ticket): void
    {
        $form = self::getForTicket((int) $ticket->getID());
        if ($form !== null) {
            Photos::forget(array_map('intval', array_column($form->getAnswers(), 'id')));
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
        global $CFG_GLPI;

        if (!$item instanceof Ticket || Session::getCurrentInterface() !== 'central') {
            return false;
        }
        $form = self::getForTicket((int) $item->getID());
        if ($form === null) {
            return false;
        }

        $can_answer = self::canAnswer($item);
        $photos     = Photos::forForm($form);
        $answers    = array_map(static function (array $row) use ($item, $photos, $CFG_GLPI): array {
            $row['options_list'] = Question::decodeOptions($row['options']);
            $row['user_name']    = $row['users_id'] > 0 ? getUserName($row['users_id']) : '';
            $row['display']      = Answer::displayValue($row);
            $row['range']        = Answer::rangeLabel($row);
            $row['nonconform']   = Answer::isNonConform($row);
            $row['input_value']  = $row['type'] === QuestionType::Number->value && $row['value'] !== null
                ? Answer::formatNumber(QuestionType::number((string) $row['value']) ?? (string) $row['value'])
                : $row['value'];
            $row['photo_list']   = array_map(static fn(array $photo): array => $photo + [
                'url'        => $CFG_GLPI['root_doc'] . '/front/document.send.php?' . http_build_query([
                    'docid' => $photo['id'], 'itemtype' => Ticket::class, 'items_id' => $item->getID(),
                ]),
                'can_remove' => self::canRemovePhoto($item, $photo),
            ], $photos[(int) $row['id']] ?? []);
            return $row;
        }, $form->getAnswers());

        TemplateRenderer::getInstance()->display('@templateforms/ticket_tab.html.twig', [
            'form'        => $form,
            'answers'     => $answers,
            'pending'     => $form->getPendingMandatory(),
            'nonconform'  => array_values(array_column(array_filter($answers, static fn(array $a): bool => $a['nonconform']), 'name')),
            'can_answer'  => $can_answer,
            'can_attach'  => self::canAttach($item),
            'yesno'       => QuestionType::yesNoLabels(),
            'form_url'    => self::getFormURL(),
            'max_photos'  => Photos::MAX_PER_UPLOAD,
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
            || Session::getCurrentInterface() !== 'central'
        ) {
            return;
        }
        $form = self::getForTicket((int) $ticket->getID());
        if ($form === null) {
            return;
        }
        $pending    = $ticket->isSolved(true) ? 0 : count($form->getPendingMandatory());
        $nonconform = count($form->getNonConformities());
        if ($pending > 0 || $nonconform > 0) {
            TemplateRenderer::getInstance()->display('@templateforms/pending_notice.html.twig', [
                'pending'    => $pending,
                'nonconform' => $nonconform,
                'tab_url'    => self::getTabUrl((int) $ticket->getID()),
            ]);
        }
    }

    public static function getTabUrl(int $tickets_id): string
    {
        return Ticket::getFormURLWithID($tickets_id) . '&forcetab=' . rawurlencode(self::class . '$1');
    }
}
