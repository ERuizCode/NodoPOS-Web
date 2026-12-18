// Reka's Select does not accept empty values, so "all" stands for no filter.
export const ALL = 'all';

export const fromSelect = (value: string): string =>
    value === ALL ? '' : value;
