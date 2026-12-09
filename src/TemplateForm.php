<?php

namespace GlpiPlugin\Templateforms;

use CommonDBChild;
use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use TicketTemplate;

/**
 * Aba "Formulário" do modelo de chamado e suas configurações.
 */
class TemplateForm extends CommonDBChild
{
    public static $itemtype = TicketTemplate::class;
    public static $items_id = 'tickettemplates_id';

    public static function getTypeName($nb = 0)
    {
        return _n('Form', 'Forms', $nb, 'templateforms');
    }

    public static function getIcon()
    {
        return 'ti ti-forms';
    }

    /**
     * Configuração do modelo. Sem registro salvo, vale o padrão: ativo e bloqueante.
     *
     * @return array{id: int, is_active: bool, is_blocking: bool}
     */
    public static function getSettings(int $templates_id): array
    {
        $form = new self();
        if (!$form->getFromDBByCrit(['tickettemplates_id' => $templates_id])) {
            return ['id' => 0, 'is_active' => true, 'is_blocking' => true];
        }
        return [
            'id'          => (int) $form->getID(),
            'is_active'   => (bool) $form->fields['is_active'],
            'is_blocking' => (bool) $form->fields['is_blocking'],
        ];
    }

    public static function saveSettings(int $templates_id, bool $is_active, bool $is_blocking): bool
    {
        $input = [
            'tickettemplates_id' => $templates_id,
            'is_active'          => (int) $is_active,
            'is_blocking'        => (int) $is_blocking,
        ];
        $form = new self();
        $id   = self::getSettings($templates_id)['id'];

        return $id > 0 ? $form->update(['id' => $id] + $input) : (bool) $form->add($input);
    }

    /**
     * Acrescenta ao modelo as perguntas de outro modelo.
     *
     * @return int quantidade copiada
     */
    public static function copyQuestions(int $from_id, int $to_id): int
    {
        $copied = 0;
        foreach (Question::getForTemplate($from_id) as $row) {
            $added = (new Question())->add(
                ['tickettemplates_id' => $to_id] + array_intersect_key($row, array_flip(Question::COPIED_FIELDS))
            );
            $copied += $added ? 1 : 0;
        }
        return $copied;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof TicketTemplate || $item->isNewItem() || !TicketTemplate::canView()) {
            return '';
        }
        $count = $_SESSION['glpishow_count_on_tabs']
            ? countElementsInTable(Question::getTable(), ['tickettemplates_id' => $item->getID()])
            : 0;
        return self::createTabEntry(self::getTypeName(1), $count, $item::class, self::getIcon());
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof TicketTemplate) {
            return false;
        }

        $bound     = static fn(mixed $value): string => $value === null || $value === ''
            ? ''
            : Answer::formatNumber(QuestionType::number((string) $value) ?? (string) $value);
        $questions = array_map(static function (array $row) use ($bound): array {
            $row['options_list'] = Question::decodeOptions($row['options']);
            $row['type_label']   = QuestionType::tryFrom($row['type'])?->label() ?? $row['type'];
            $row['min_text']     = $bound($row['min_value'] ?? null);
            $row['max_text']     = $bound($row['max_value'] ?? null);

            // Resumo das regras da pergunta, para a lista.
            $details = [];
            if ($row['options_list'] !== []) {
                $details[] = implode(', ', $row['options_list']);
            }
            if (($range = Answer::rangeLabel($row)) !== '') {
                $details[] = sprintf(__('Expected: %s', 'templateforms'), $range);
            } elseif ($row['type'] === QuestionType::Number->value && $row['unit'] !== '') {
                $details[] = $row['unit'];
            }
            if ($row['type'] === QuestionType::YesNo->value && $row['alert_value'] !== '') {
                $details[] = sprintf(__('Problem if: %s', 'templateforms'), QuestionType::yesNoLabels()[$row['alert_value']] ?? $row['alert_value']);
            }
            $details[] = match ((int) $row['photos']) {
                Answer::PHOTOS_REQUIRED => __('Photo required', 'templateforms'),
                Answer::PHOTOS_OPTIONAL => __('Photos allowed', 'templateforms'),
                default                 => __('No photos', 'templateforms'),
            };
            if (!$row['allow_note']) {
                $details[] = __('No note', 'templateforms');
            }
            $row['details'] = $details;
            return $row;
        }, Question::getForTemplate((int) $item->getID()));

        TemplateRenderer::getInstance()->display('@templateforms/template_tab.html.twig', [
            'template'     => $item,
            'settings'     => self::getSettings((int) $item->getID()),
            'questions'    => $questions,
            'types'        => QuestionType::labels(),
            'can_edit'     => $item->can($item->getID(), UPDATE),
            'settings_url' => self::getFormURL(),
            'question_url' => Question::getFormURL(),
        ]);
        return true;
    }

    public static function onTemplatePurged(TicketTemplate $template): void
    {
        $criteria = ['tickettemplates_id' => $template->getID()];
        (new Question())->deleteByCriteria($criteria, true, false);
        (new self())->deleteByCriteria($criteria, true, false);
    }
}
