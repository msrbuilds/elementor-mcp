# Integration specs and plans

The 13-point checklist every integration spec and plan passes before review.

### Integration specs and plans

Walk every write, undo and recovery path through this list before a spec or plan goes to review. External reviews raised each item more than once across the 3.19.0 integrations.

1. Lease every object a write touches (links, parents, children, cascade targets) in one fixed order, never waiting; recompute the affected set and run every check inside the locks.
2. `EMCP_Tools_Change_Log::rollback()` checks blockers and conflicts outside any lease, so undo takes the write's leases and rechecks the after-version and blockers inside them; `force` skips only the version check. Test the interleaving.
3. Versions cover every child and link row a write or undo depends on (plan contents, booking-to-period links, per-employee rows, term meta).
4. Restores validate the links they put back (target exists, right type, not trashed), else `linked_unavailable` with nothing written.
5. Direct restores re-check the plugin's live constraints they bypass (slots, capacity, uniqueness).
6. Multi-step writes keep before-images and a journal of created ids, recover on any error after the first change, and answer `partial_write` with a recovery History entry when recovery fails.
7. Plugins commit and then run hooks and notifications that can throw: reconcile after every throw, and attribute created rows positively from this process's own statements, never from table-wide id marks or matching fields; when unsure, touch nothing and report it. The `query` filter runs before execution and before `flush()`, so a statement's outcome (`last_query`, `last_error`, `rows_affected`, `insert_id`) is read at the next statement's filter or at the end; ids are per table, never compare them across inserts.
8. A plugin's `START TRANSACTION` on `$wpdb` commits EMCP's or stays open after a throw: `ROLLBACK` after throws, never nest.
9. Find every cascade and side effect in the source (enrolment cascades, hooks that `exit`, untrash to `draft`, emails, payments, caches) and decide each.
10. Single reads check access per object; lists restrict inside the query so totals are right.
11. Later real work (bookings, attempts, progress, payments) blocks an undo even with `force`.
12. Clearing a field works on every transport; test it.
13. Walk the smoke steps in order: no step may invalidate a later step's preconditions.
