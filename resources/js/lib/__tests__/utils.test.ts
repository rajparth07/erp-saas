import { describe, expect, it } from 'vite-plus/test';
import { cn, toUrl } from '@/lib/utils';

describe('cn', () => {
    it('merges conflicting Tailwind classes, keeping the last one', () => {
        expect(cn('px-2 py-1', 'px-4')).toBe('py-1 px-4');
    });

    it('drops falsy values', () => {
        expect(cn('text-sm', false, undefined, null, 'font-medium')).toBe(
            'text-sm font-medium',
        );
    });
});

describe('toUrl', () => {
    it('returns string hrefs unchanged', () => {
        expect(toUrl('/dashboard')).toBe('/dashboard');
    });

    it('extracts the url from a route definition object', () => {
        expect(toUrl({ url: '/login', method: 'get' })).toBe('/login');
    });
});
