// Words that say nothing about which store it is, so they never become its code.
const FILLER = new Set([
    'tienda',
    'sucursal',
    'store',
    'shop',
    'branch',
    'de',
    'del',
    'la',
    'el',
    'los',
    'las',
    'y',
    'the',
    'of',
    'and',
]);

const takenSet = (taken: string[]) =>
    new Set(taken.map((code) => code.toUpperCase()));

// First free code like T01, T02… (or C01… for registers).
export const nextCode = (prefix: string, taken: string[]): string => {
    const used = takenSet(taken);
    for (let i = 1; ; i++) {
        const code = `${prefix}${String(i).padStart(2, '0')}`;
        if (!used.has(code)) return code;
    }
};

// "Tienda del centro" -> CENTRO; up to two meaningful words, a number appended when taken. Null when the name has none.
export const codeFromName = (name: string, taken: string[]): string | null => {
    const words = name
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toUpperCase()
        .split(/[^A-Z0-9]+/)
        .filter((word) => word !== '' && !FILLER.has(word.toLowerCase()));
    const base = words.slice(0, 2).join('-').slice(0, 17).replace(/-+$/, '');
    if (base === '') return null;
    const used = takenSet(taken);
    if (!used.has(base)) return base;
    for (let i = 2; ; i++) if (!used.has(`${base}${i}`)) return `${base}${i}`;
};
