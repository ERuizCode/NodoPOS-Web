// Quantities travel in thousandths: up to 3 decimals, no trailing zeros.
export const formatQuantity = (thousandths: number): string =>
    String(thousandths / 1000);

// Pieces and boxes are counted whole; other units take up to 3 decimals.
export const isWholeUnit = (unit: string): boolean =>
    unit === 'piece' || unit === 'box';

export const stepFor = (unit: string): string =>
    isWholeUnit(unit) ? '1' : '0.001';

export const signed = (thousandths: number): string =>
    `${thousandths > 0 ? '+' : ''}${formatQuantity(thousandths)}`;
