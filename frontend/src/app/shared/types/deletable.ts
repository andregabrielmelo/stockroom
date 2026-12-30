/**
 * A record the API soft-deletes (categories, products, customers): DELETE sets `deleted_at`, and
 * POST .../restore clears it.
 */
export interface Deletable {
  /** When it was deleted (ISO 8601); null while it isn't. */
  deleted_at: string | null;
}

/** Whether the API has soft-deleted `record`. */
export function isDeleted(record: Deletable): boolean {
  return record.deleted_at !== null;
}
