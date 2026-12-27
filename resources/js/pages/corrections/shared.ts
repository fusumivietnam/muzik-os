export type CorrectionValue =
    | string
    | number
    | {
          year: number;
          month?: number;
          day?: number;
      }
    | null;

export function valueLabel(value: CorrectionValue | undefined): string {
    if (value == null) {
        return 'Not available';
    }
    if (typeof value === 'object') {
        return [value.year, value.month, value.day]
            .filter((part) => part !== undefined)
            .join('-');
    }

    return String(value);
}

export function categoryLabel(category: string): string {
    return category.replaceAll('_', ' ');
}

export const fieldClass =
    'w-full min-w-0 rounded-md border border-input bg-background px-3 py-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';

export async function correctionCommand(
    url: string,
    data: object,
): Promise<string | null> {
    try {
        const cookie = document.cookie
            .split('; ')
            .find((entry) => entry.startsWith('XSRF-TOKEN='));
        if (!cookie) {
            return 'Session unavailable. Reload this page.';
        }
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent(
                    cookie.slice('XSRF-TOKEN='.length),
                ),
            },
            body: JSON.stringify(data),
            redirect: 'manual',
        });
        if (response.type === 'opaqueredirect' || response.status === 303) {
            return null;
        }
        switch (response.status) {
            case 409:
                return 'Context changed or expired. Reload before continuing.';
            case 422:
                return 'Check the entered values and required fields.';
            case 429:
                return 'Too many requests. Try again later.';
            case 413:
                return 'The submitted text is too large.';
            case 419:
                return 'Session expired. Reload this page.';
            case 403:
                return 'You are not authorized to perform this action.';
            case 404:
                return 'This correction target is unavailable.';
            default:
                return 'The request could not be confirmed. Check before submitting again.';
        }
    } catch {
        return 'The request could not be confirmed. Check before submitting again.';
    }
}
