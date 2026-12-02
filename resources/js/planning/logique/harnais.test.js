import { describe, expect, it } from 'vitest';

describe('harnais Vitest', () => {
    it('tourne sans DOM', () => {
        expect(typeof document).toBe('undefined');
    });
});
