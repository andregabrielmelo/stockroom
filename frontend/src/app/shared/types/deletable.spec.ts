import { isDeleted } from './deletable';

describe('isDeleted', () => {
  it('is true once deleted_at is set', () => {
    expect(isDeleted({ deleted_at: '2026-12-30T15:00:00+00:00' })).toBe(true);
    expect(isDeleted({ deleted_at: null })).toBe(false);
  });
});
