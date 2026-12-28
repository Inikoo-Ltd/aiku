<?php

namespace App\Spreadsheets;

use Maatwebsite\Excel\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Calculation\CalculationParserOnly;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use Throwable;

class ValueBinder extends DefaultValueBinder
{
    private const array OPERATORS = ['+', '-', '*', '/', '^', '&', ':', '=', '<>', '<', '>', '<=', '>='];

    public static function dataTypeForValue(mixed $value): string
    {
        if (is_string($value) && (self::isCodeWithExponent($value) || self::isTextAfterEqualsSign($value))) {
            return DataType::TYPE_STRING;
        }

        return parent::dataTypeForValue($value);
    }

    private static function isCodeWithExponent(string $value): bool
    {
        return preg_match('/^[+-]?\d+E\+?\d+$/i', $value) === 1 && $value > PHP_INT_MAX;
    }

    private static function isTextAfterEqualsSign(string $value): bool
    {
        if (!str_starts_with($value, '=')) {
            return false;
        }

        try {
            $tokens = CalculationParserOnly::getParserInstance()->parseFormula($value);
        } catch (Throwable) {
            return true;
        }

        $operators = array_column(array_filter($tokens ?: [], fn (array $token): bool => $token['type'] === 'Binary Operator'), 'value');

        return !$tokens || array_diff($operators, self::OPERATORS) !== [];
    }
}
