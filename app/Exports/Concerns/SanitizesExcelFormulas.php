<?php

declare(strict_types=1);

namespace App\Exports\Concerns;

trait SanitizesExcelFormulas
{
    /**
     * Neutralizes spreadsheet formula / DDE injection payloads (OWASP CSV/Excel Injection).
     *
     * Any user-controlled string beginning with `=`, `+`, `-`, `@`, tab, or carriage return
     * (even when preceded by whitespace/control characters) is prefixed with a single quote (`'`)
     * so Excel, LibreOffice Calc, and PhpSpreadsheet treat it strictly as literal text.
     */
    protected function sanitizeFormulaValue(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if ($value === '-') {
            return '-';
        }

        if (preg_match('/^[\s\x00-\x1F]*[=+\-@\t\r]/u', $value) === 1) {
            return "'" . $value;
        }

        return $value;
    }
}
