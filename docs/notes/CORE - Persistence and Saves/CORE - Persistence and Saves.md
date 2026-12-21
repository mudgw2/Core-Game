# CORE — Persistence and Saves

**Status:** Proposed  
**Project:** CORE  
**Last updated:** 2026-10-23

## 1. Purpose

CORE must preserve player progress and game-world changes between sessions.

The initial implementation will use JSON and flat-file storage accessed through PHP.

Persistence must support account records, characters, universe identity, procedural generation, shared world changes, and future external access to authorized game data.

## 2. Core Persistence Principle

**The universe seed establishes the shared universe identity; persistent records preserve the changes made to that universe.**

Two players using the same shared seed must resolve to the same universe and its shared persistent state.

The system must not create independent universe save states merely because different accounts supplied the same seed.

Account-specific information remains separate from shared universe data.

## 3. Account Persistence

Account records identify individual players.

The initial registration model uses:

- Required username.
    
- Required password.
    
- Optional email address.
    
- Unique internal account ID.
    

The persistence layer must support account creation and retrieval without exposing sensitive account information to other players.

Passwords must never be stored as plaintext.

Account security will be developed as a distinct system, but the storage design must anticipate secure credential handling and appropriate access controls.

## 4. Character Persistence

Character records contain character identity, ownership, and persistent character state.

A character has a unique character ID and a relationship to its owning account.

The initial player workflow requires an account holder to create their first character before beginning play.

Character data may include attributes, skills, progression, inventory, equipment, and references to associated entities.

The exact record format will be established when the Characters module is implemented.

## 5. Universe Identity and Seed Resolution

A universe has a unique internal ID associated with its seed.

When a player supplies a shared seed, CORE should:

1. Validate and normalize the seed.
    
2. Resolve it to the corresponding universe identity.
    
3. Retrieve or generate the appropriate baseline.
    
4. Load persistent changes associated with that universe.
    
5. Establish the character's applicable universe context.
    
6. Present the resulting state according to the game's rules.
    

The seed must resolve to the same universe identity for all participants using that shared seed.

Seed handling must not expose the seed unnecessarily or treat possession of a seed as unrestricted authorization.

## 6. Categories of Persistent Data

### Account Data

Account records, credentials, and account-specific settings.

### Character Data

Character identity, progression, inventory, equipment, and other character-specific state.

### Universe Metadata

Universe ID, seed association, generator version, and relevant metadata.

### Generated Baseline

Procedural content derived from the universe seed and generation rules.

CORE may regenerate baseline content when that is reliable and efficient, or store selected generated records when needed for performance or stable entity references.

### Persistent Universe Changes

Changes such as resource extraction, construction, business operations, market changes, and creation or destruction of persistent entities.

These changes must be associated with the appropriate universe and affected entities.

### Activity Records

CORE may retain records of significant activities to support history, debugging, analysis, and future external feeds.

The exact event-recording model remains open.

## 7. Shared Universe State

The persistence layer must ensure that players sharing a universe encounter the same persistent changes.

For example, if one character mines a resource deposit, the remaining resource state must be saved against the shared universe rather than only in that character's private data.

When another authorized character encounters the same deposit, CORE should apply the same persisted state.

The same principle applies to businesses, construction, markets, and other shared entities.

## 8. Flat-File Storage

The initial implementation will use JSON and flat files.

The persistence layer should define common operations for locating, reading, validating, writing, and recovering records.

Individual game modules should not invent incompatible storage conventions or directly modify another module's internal files.

Potential approaches include grouping records by data category, universe ID, or entity ID.

The final file and directory structure remains undecided.

## 9. Safe Writes and Data Integrity

The implementation should consider:

- Validating data before writing.
    
- Avoiding partial writes that replace valid records.
    
- Detecting failed writes.
    
- Maintaining recoverable backups where appropriate.
    
- Preventing unintended overwrites.
    
- Checking record state before applying conflicting changes.
    
- Logging failures with useful diagnostic context.
    

Operations that affect multiple records require particular care.

For example, a business transaction might need to update currency, ownership, and business state. CORE must define how to avoid leaving those records inconsistent if one part of the operation fails.

## 10. Concurrent Access

A shared universe may receive multiple requests that attempt to modify the same data.

Examples include competing mining actions, purchases, crafting operations, or business transactions.

The persistence design must prevent concurrent writes from silently losing changes or creating invalid state.

Possible approaches include file locking, serialized write operations, version checks, and coordinated update procedures.

The selected approach must be tested before concurrent shared-world operations are introduced.

## 11. Save Compatibility

Stored records and procedural generation rules will evolve.

CORE should track relevant schema and generator versions.

When loading an older save, the application should determine whether it is compatible, requires migration, or cannot safely be loaded.

Changing the generation algorithm must not silently replace an established universe with an incompatible baseline.

Backups and explicit migration procedures should be considered before potentially destructive changes.

## 12. Error Handling and Recovery

Persistence failures must be reported clearly.

Examples include invalid JSON, missing records, failed writes, permission problems, conflicting updates, and incompatible data versions.

The system should distinguish between a legitimately nonexistent record and an unexpected missing or corrupted record.

Where recovery is possible, it should follow a defined procedure rather than silently inventing replacement data.

Logs should identify the relevant module, operation, error, and non-sensitive record identifiers. They must not expose passwords or secret seeds.

## 13. Relationship to the REST API

The future RESTful API will retrieve selected data through defined application and persistence interfaces.

External clients should not access internal JSON files directly.

API requests must respect authentication, authorization, and data visibility rules.

The API may eventually support activity history, analysis, and feeds, but its data access should remain independent of the physical storage layout.

## 14. Initial Persistence Tests

The initial implementation should demonstrate that CORE can:

1. Resolve a seed to a consistent universe identity.
    
2. Generate a reproducible baseline.
    
3. Save and reload a persistent change.
    
4. Apply that change to the correct universe.
    
5. Resolve the same seed again and recover the same persistent state.
    
6. Keep account information separate from shared universe data.
    
7. Detect malformed records and failed writes.
    
8. Produce useful logs when operations fail.
    

Additional tests should verify safe concurrent updates before shared multi-player operations are introduced.

## 15. Open Questions

- What flat-file layout will be used?
    
- Which generated entities should be stored?
    
- How will seed-to-universe resolution work?
    
- How will multi-record operations be coordinated?
    
- What locking or write-serialization strategy will be used?
    
- How will saves be backed up and recovered?
    
- How will schema and generator migrations work?
    
- What activity history will be retained?
    
- Which records will be exposed through the REST API?
    

These questions will be answered as the corresponding implementation requirements become clearer.