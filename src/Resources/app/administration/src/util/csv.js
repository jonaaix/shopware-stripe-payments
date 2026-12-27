const BYTE_ORDER_MARK = '\ufeff';

export default function csv(rows, locale) {
    const decimal = new Intl.NumberFormat(locale, { minimumFractionDigits: 2, maximumFractionDigits: 3, useGrouping: false });
    const separator = decimal.format(0).includes(',') ? ';' : ',';
    const cell = (value) => {
        if (typeof value === 'number') {
            return decimal.format(value);
        }
        // A leading quote keeps spreadsheets from running a text as a formula.
        const text = String(value ?? '').replace(/^[=+\-@\t\r]/, "'$&");

        return `"${text.replaceAll('"', '""')}"`;
    };

    return BYTE_ORDER_MARK + rows.map((row) => `${row.map(cell).join(separator)}\r\n`).join('');
}
