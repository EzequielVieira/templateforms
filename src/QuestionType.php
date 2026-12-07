<?php

namespace GlpiPlugin\Templateforms;

use DateTime;
use InvalidArgumentException;

/**
 * Tipos de pergunta e validação das respostas.
 */
enum QuestionType: string
{
    case Text     = 'text';
    case Textarea = 'textarea';
    case Number   = 'number';
    case Date     = 'date';
    case Select   = 'select';
    case Checkbox = 'checkbox';

    public function label(): string
    {
        return match ($this) {
            self::Text     => __('Short text', 'templateforms'),
            self::Textarea => __('Long text', 'templateforms'),
            self::Number   => __('Number', 'templateforms'),
            self::Date     => __('Date', 'templateforms'),
            self::Select   => __('List', 'templateforms'),
            self::Checkbox => __('Checkbox', 'templateforms'),
        };
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        $labels = [];
        foreach (self::cases() as $case) {
            $labels[$case->value] = $case->label();
        }
        return $labels;
    }

    /**
     * Normaliza o valor enviado. Vazio (ou caixa desmarcada) vira null = "sem resposta".
     *
     * @param string[] $options opções válidas, para o tipo lista
     *
     * @throws InvalidArgumentException se o valor não é válido para o tipo
     */
    public function normalize(string $value, array $options = []): ?string
    {
        $value = trim($value);
        if ($value === '' || ($this === self::Checkbox && $value === '0')) {
            return null;
        }

        switch ($this) {
            case self::Number:
                $value = str_replace(',', '.', $value);
                $valid = is_numeric($value);
                break;
            case self::Date:
                $date  = DateTime::createFromFormat('!Y-m-d', $value);
                $valid = $date !== false && $date->format('Y-m-d') === $value;
                break;
            case self::Select:
                $valid = in_array($value, $options, true);
                break;
            case self::Checkbox:
                $valid = $value === '1';
                break;
            default:
                $valid = true;
        }

        if (!$valid) {
            throw new InvalidArgumentException('Invalid answer');
        }
        return $value;
    }
}
