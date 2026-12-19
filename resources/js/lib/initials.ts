export type InitialsApi = {
    getInitials: (fullName?: string) => string;
};

// The name's first real character (a letter of any script, or a digit): brackets, dots and symbols are skipped.
export function getInitials(fullName?: string): string {
    return fullName?.match(/[\p{L}\p{N}]/u)?.[0].toUpperCase() ?? '';
}

export function initialsApi(): InitialsApi {
    return { getInitials };
}
