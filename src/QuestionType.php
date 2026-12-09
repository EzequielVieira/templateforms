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
    case YesNo    = 'yesno';

    /** Respostas do tipo Sim / Não / Não se aplica, como ficam no banco. */
    public const YES = 'yes';
    public const NO  = 'no';
    public const NA  = 'na';

    public function label(): string
    {
        return match ($this) {
            self::Text     => __('Short text', 'templateforms'),
            self::Textarea => __('Long text', 'templateforms'),
            self::Number   => __('Number', 'templateforms'),
            self::Date     => __('Date', 'templateforms'),
            self::Select   => __('List', 'templateforms'),
            self::Checkbox => __('Checkbox', 'templateforms'),
            self::YesNo    => __('Yes / No / Not applicable', 'templateforms'),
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

    /** @return array<string, string> respostas possíveis do tipo Sim / Não / Não se aplica */
    public static function yesNoLabels(): array
    {
        return [
            self::YES => __('Yes'),
            self::NO  => __('No'),
            self::NA  => __('N/A', 'templateforms'),
        ];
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
                $value = self::number($value);
                $valid = $value !== null;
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
            case self::YesNo:
                $valid = in_array($value, [self::YES, self::NO, self::NA], true);
                break;
            default:
                $valid = true;
        }

        if (!$valid) {
            throw new InvalidArgumentException('Invalid answer');
        }
        return $value;
    }

    /**
     * Número digitado com vírgula ou ponto decimal, como texto com ponto. Null se não for número.
     */
    public static function number(string $value): ?string
    {
        $value = str_replace([' ', ','], ['', '.'], trim($value));
        if (preg_match('/^[+-]?(\d+(\.\d*)?|\.\d+)$/', $value) !== 1) {
            return null;
        }
        // Tira zeros sobrando: "21.50" vira "21.5", "18.0000" (do banco) vira "18".
        if (str_contains($value, '.')) {
            $value = rtrim(rtrim($value, '0'), '.');
        }
        $value = (string) preg_replace('/^(-?)\./', '${1}0.', ltrim($value, '+'));
        return $value === '-0' ? '0' : $value;
    }
}
