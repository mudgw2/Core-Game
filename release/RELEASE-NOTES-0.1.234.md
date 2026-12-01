# CORE 0.1.234

## Universe Management Workbench redesign

The Universe tab now starts with a structured listing of saved universes. Each row presents the universe identity, original generation seed, share-code status, enabled/disabled state, lock state and right-aligned lifecycle actions.

The listing is server-paginated at 50 records per page and includes First, Previous, Next and Last controls. Search and status filters are also handled server-side.

Selecting a row loads the saved universe and enables Modules & Mechanics, Characters & Travel, and Scanning & Discoveries. These tabs remain unavailable until a selection exists. Selection remains active as the user navigates Workbench areas.

Multiple universes can remain enabled at once. Selected, enabled, disabled and locked are separate concepts.

## Share-code handling

CORE stores share-code hashes, not plaintext codes. Existing tokens cannot be recovered. The local development Workbench now offers Generate / Rotate to issue a fresh code and reveal it once. Copy and safely retain the token; later visits show only that a code exists.

## Installation

Extract the updated-files-only patch into the active CORE web root and allow overwrites. Verify `config/version.php` returns `0.1.234`, then hard-refresh the Workbench.

## Verification

- 217 CLI regression tests PASS, 0 FAIL.
- 173 API QA checks PASS, 0 FAIL.
- PHP syntax checks PASS.
- Admin JavaScript syntax check PASS.
- Live browser/Apache QA remains outstanding.
