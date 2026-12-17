// Quantities travel in thousandths: up to 3 decimals, no trailing zeros.
export const formatQuantity = (thousandths: number): string =>
    String(thousandths / 1000);
