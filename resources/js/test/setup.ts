import '@testing-library/jest-dom/vitest';
import { cleanup } from '@testing-library/react';
import { afterEach } from 'vite-plus/test';

// Browser APIs that jsdom lacks and Radix or cmdk use.
class ResizeObserverStub {
    observe(): void {}
    unobserve(): void {}
    disconnect(): void {}
}

globalThis.ResizeObserver ??= ResizeObserverStub;
const noop = (): void => {};
const stubs: Record<string, unknown> = {
    scrollIntoView: noop,
    hasPointerCapture: () => false,
    releasePointerCapture: noop,
};

for (const [name, stub] of Object.entries(stubs)) {
    if (!(name in Element.prototype)) {
        Object.defineProperty(Element.prototype, name, { value: stub });
    }
}

afterEach(() => {
    cleanup();
});
