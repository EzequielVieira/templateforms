<?php

namespace GlpiPlugin\Templateforms;

use CommonDBChild;

/**
 * Cópia de uma pergunta dentro do chamado, com a resposta do técnico.
 *
 * Os métodos estáticos recebem a linha do banco e servem também a outros plugins
 * (o Técnico Móvel usa os mesmos critérios de não conformidade e de exibição).
 */
class Answer extends CommonDBChild
{
    public static $itemtype        = TicketForm::class;
    public static $items_id        = 'plugin_templateforms_ticketforms_id';
    public static $logs_for_parent = false; // o histórico vai para o chamado, em TicketForm::saveAnswers()

    /** Fotos: não permitidas, opcionais ou exigidas. */
    public const PHOTOS_NONE     = 0;
    public const PHOTOS_OPTIONAL = 1;
    public const PHOTOS_REQUIRED = 2;

    public static function getTypeName($nb = 0)
    {
        return _n('Answer', 'Answers', $nb, 'templateforms');
    }

    /**
     * Resposta fora do esperado: "Sim/Não" igual à resposta de alerta, ou número fora da faixa.
     *
     * @param array<string, mixed> $row
     */
    public static function isNonConform(array $row): bool
    {
        $value = $row['value'] ?? null;
        if ($value === null) {
            return false;
        }
        return match ($row['type'] ?? '') {
            QuestionType::YesNo->value  => in_array($row['alert_value'] ?? '', [QuestionType::YES, QuestionType::NO], true)
                && $value === $row['alert_value'],
            QuestionType::Number->value => self::outOfRange((string) $value, $row['min_value'] ?? null, $row['max_value'] ?? null),
            default                     => false,
        };
    }

    private static function outOfRange(string $value, mixed $min, mixed $max): bool
    {
        $number = (float) $value;
        return ($min !== null && $min !== '' && $number < (float) $min)
            || ($max !== null && $max !== '' && $number > (float) $max);
    }

    /**
     * Resposta como texto para leitura (tela, histórico, relatório). Vazio se não respondida.
     *
     * @param array<string, mixed> $row
     */
    public static function displayValue(array $row): string
    {
        $value = $row['value'] ?? null;
        $type  = $row['type'] ?? '';
        if ($type === QuestionType::Checkbox->value) {
            return $value === null ? __('No') : __('Yes');
        }
        if ($value === null) {
            return '';
        }
        return match ($type) {
            QuestionType::YesNo->value  => QuestionType::yesNoLabels()[$value] ?? (string) $value,
            QuestionType::Number->value => trim(self::formatNumber((string) $value) . ' ' . ($row['unit'] ?? '')),
            QuestionType::Date->value   => (string) \Html::convDate((string) $value),
            default                     => (string) $value,
        };
    }

    /**
     * Faixa esperada de uma pergunta de número, como "18 a 24 °C". Vazio se não houver.
     *
     * @param array<string, mixed> $row
     */
    public static function rangeLabel(array $row): string
    {
        if (($row['type'] ?? '') !== QuestionType::Number->value) {
            return '';
        }
        $min  = self::bound($row['min_value'] ?? null);
        $max  = self::bound($row['max_value'] ?? null);
        $unit = trim((string) ($row['unit'] ?? ''));
        $text = match (true) {
            $min !== '' && $max !== '' => sprintf(__('%1$s to %2$s', 'templateforms'), $min, $max),
            $min !== ''                => sprintf(__('at least %s', 'templateforms'), $min),
            $max !== ''                => sprintf(__('at most %s', 'templateforms'), $max),
            default                    => '',
        };
        return $text === '' ? '' : trim("$text $unit");
    }

    private static function bound(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        return self::formatNumber(QuestionType::number((string) $value) ?? (string) $value);
    }

    /** Número com a vírgula ou o ponto decimal que o usuário escolheu no GLPI. */
    public static function formatNumber(string $value): string
    {
        // Formatos do GLPI com vírgula decimal: "1 234,56" (2) e "1234,56" (4).
        $comma = in_array((int) ($_SESSION['glpinumber_format'] ?? 0), [2, 4], true);
        return $comma ? str_replace('.', ',', $value) : $value;
    }
}
