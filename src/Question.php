<?php

namespace GlpiPlugin\Templateforms;

use CommonDBChild;
use Session;
use TicketTemplate;

/**
 * Pergunta definida em um modelo de chamado.
 */
class Question extends CommonDBChild
{
    public static $itemtype = TicketTemplate::class;
    public static $items_id = 'tickettemplates_id';
    public $dohistory       = true;

    public static function getTypeName($nb = 0)
    {
        return _n('Question', 'Questions', $nb, 'templateforms');
    }

    public static function getIcon()
    {
        return 'ti ti-forms';
    }

    /** @return array<int, array<string, mixed>> perguntas do modelo, na ordem de exibição */
    public static function getForTemplate(int $templates_id): array
    {
        global $DB;

        return array_values(iterator_to_array($DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['tickettemplates_id' => $templates_id],
            'ORDER' => ['rank ASC', 'id ASC'],
        ])));
    }

    /** @return string[] */
    public static function decodeOptions(?string $json): array
    {
        $options = json_decode((string) $json, true);
        return is_array($options) ? array_values(array_filter($options, 'is_string')) : [];
    }

    public function prepareInputForAdd($input)
    {
        $input = $this->validateInput($input + ['name' => '', 'type' => 'text']);
        if ($input === false) {
            return false;
        }

        if (!isset($input['rank'])) {
            $existing      = self::getForTemplate((int) ($input['tickettemplates_id'] ?? 0));
            $input['rank'] = $existing === [] ? 1 : (int) end($existing)['rank'] + 1;
        }
        return parent::prepareInputForAdd($input);
    }

    public function prepareInputForUpdate($input)
    {
        // Uma pergunta nunca muda de modelo.
        unset($input['tickettemplates_id']);

        $input = $this->validateInput($input);
        return $input === false ? false : parent::prepareInputForUpdate($input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function validateInput(array $input): array|false
    {
        if (isset($input['name'])) {
            $input['name'] = mb_substr(trim((string) $input['name']), 0, 255);
            if ($input['name'] === '') {
                return $this->refuse(__('The question text is required.', 'templateforms'));
            }
        }

        $type = QuestionType::tryFrom((string) ($input['type'] ?? $this->fields['type'] ?? ''));
        if ($type === null) {
            return $this->refuse(__('Unknown question type.', 'templateforms'));
        }

        // A tela envia uma opção por linha; o banco guarda JSON.
        if (isset($input['_options_text'])) {
            $lines = array_map('trim', preg_split('/\R/u', (string) $input['_options_text']) ?: []);
            $lines = array_values(array_unique(array_filter($lines, static fn(string $l): bool => $l !== '')));
            $input['options'] = json_encode($lines, JSON_UNESCAPED_UNICODE);
        }

        if ($type !== QuestionType::Select) {
            $input['options'] = null;
        } elseif (self::decodeOptions($input['options'] ?? $this->fields['options'] ?? null) === []) {
            return $this->refuse(__('A list question needs at least one option.', 'templateforms'));
        }

        return $input;
    }

    private function refuse(string $message): false
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);
        return false;
    }

    /**
     * Troca a posição com a pergunta vizinha.
     */
    public function move(string $direction): void
    {
        global $DB;

        $rows = self::getForTemplate((int) $this->fields['tickettemplates_id']);
        $ids  = array_map('intval', array_column($rows, 'id'));
        $from = array_search((int) $this->getID(), $ids, true);
        if ($from === false) {
            return;
        }
        $to = $direction === 'up' ? $from - 1 : $from + 1;
        if (!isset($ids[$to])) {
            return;
        }

        [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
        foreach ($ids as $index => $id) {
            $DB->update(self::getTable(), ['rank' => $index + 1], ['id' => $id]);
        }
    }
}
