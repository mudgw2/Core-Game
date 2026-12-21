# CORE — Data Architecture

**Status:** Proposed  
**Project:** CORE  
**Last updated:** 2026-10-23

## 1. Purpose

CORE requires a consistent data architecture for accounts, characters, universes, game entities, and persistent activities.

The initial implementation will use JSON and flat-file storage, with PHP responsible for validating, processing, and managing game data.

The architecture must support unique identifiers, account privacy, shared seeded universes, persistent world changes, module interoperability, and future external API access.

## 2. Unique Identifiers

CORE will use unique identifiers to distinguish individual records and entities.

A seed and a unique identifier have different purposes.

A seed determines procedural generation and helps players resolve the same universe. A unique identifier distinguishes a particular record or entity.

Identifiers will be required for entities such as:

- Accounts.
    
- Characters.
    
- Universes.
    
- Star systems and celestial bodies.
    
- Ships and items.
    
- Resources.
    
- Businesses.
    
- Stations and settlements.
    
- Missions.
    
- Persistent activity records.
    

The exact identifier format remains an implementation decision.

Identifiers should remain stable when an entity's display name or other descriptive properties change.

Records should reference related entities by ID where appropriate instead of duplicating complete records.

## 3. Accounts

An account identifies an individual player.

The initial registration model will request limited information:

- **Username:** Required.
    
- **Password:** Required.
    
- **Email address:** Optional.
    

Each account will have a unique internal account ID.

The username is a player-facing identifier, while the internal account ID is the stable reference used by CORE.

Account records may also contain references to the player's characters and universe-related information.

The precise account schema will be defined during implementation.

### Account Privacy

Account information must be separated from shared universe data.

A player sharing a universe with another player does not thereby share their account credentials, private account information, or unrelated character data.

Passwords must be stored using an appropriate password-hashing mechanism, never as plaintext.

Authentication and account security are separate implementation responsibilities, but the data model must accommodate them.

## 4. Characters

Each character will have a unique character ID and an explicit relationship to its owning account.

The initial player lifecycle requires the player to create their first character after registering an account.

Character records may contain:

- Character name and identity.
    
- Attributes and skills.
    
- Progression.
    
- Inventory and equipment.
    
- Character-specific state.
    
- References to associated entities.
    
- Universe context, where required by the game rules.
    

The exact schema will be defined as the character system is developed.

CORE must validate character ownership and other relevant relationships before accepting operations that modify a character.

## 5. Universe Seeds and Identity

A universe seed is a secret word or phrase shared between players who want to participate in the same universe.

For example, two players might share the seed `SilverComet`.

When either player supplies the seed, CORE should resolve it to the same universe rather than creating an independent universe for each player.

Each universe will have a unique internal universe ID associated with its seed.

The seed is used to:

- Determine the procedural baseline.
    
- Allow players to identify or join a shared universe.
    
- Reproduce generated content when the seed, generation version, and relevant configuration are the same.
    

The seed is not a substitute for the unique IDs of individual entities.

### Seed Assignment

CORE is intended to provide players with a seed associated with their universe.

The exact workflow remains to be defined. A newly created universe may receive a newly generated seed, while an existing universe may be joined using a seed shared by another player.

The data model should not assume that every account can have only one universe or that every universe has only one participant unless those rules are explicitly adopted.

### Seed Security

A seed should be treated as a universe-sharing secret, not as a replacement for account authentication or authorization.

CORE should avoid exposing seeds unnecessarily in logs, public API responses, or unrelated account data.

The game must define what permissions a player receives when joining a universe.

## 6. Universe Data

Universe data has two major categories.

### Generated Baseline

Deterministic content generated from the seed and applicable generation rules.

Examples include:

- Galaxy layout.
    
- Star systems.
    
- Celestial bodies.
    
- Initial environmental properties.
    
- Other procedural content.
    

### Persistent Universe State

Changes that occur during gameplay.

Examples include:

- Resource extraction.
    
- Construction.
    
- Business development.
    
- Market changes.
    
- Creation or destruction of persistent entities.
    
- Other lasting world changes.
    

Both categories must be associated with the same universe identity.

Players sharing a universe must resolve to the same persistent universe dataset.

## 7. Entity Relationships

CORE will maintain explicit relationships between accounts, characters, universes, and other entities.

Examples include:

- An account owns or manages characters.
    
- A character belongs to an account.
    
- A character operates within a universe.
    
- A ship may be associated with a character or business.
    
- A business may have an owner and an associated universe.
    
- A mining activity may reference a character, resource deposit, and universe.
    
- A crafting activity may reference a character, required materials, and resulting item.
    
- An activity record may reference the universe and entities affected by an operation.
    

These examples do not establish final gameplay rules.

Relationships must be validated when records are created or modified. CORE should not assume that an entity exists, belongs to a particular universe, or is accessible merely because a client supplied its ID.

## 8. Module Data Contracts

Modules must exchange data through documented contracts.

For example, Businesses may need information from Characters to determine whether a character can establish or operate a business.

The contract should specify:

- Required identifiers.
    
- Required account or universe context.
    
- Expected input types.
    
- The result structure.
    
- Possible failure conditions.
    
- Applicable ownership and permission checks.
    

The receiving module must validate the result before using it.

Modules should not depend on another module's private file layout or undocumented data structures.

## 9. JSON Validation and Schema Evolution

JSON records must be validated before being used as authoritative game data.

Validation should cover:

- Syntax.
    
- Required fields.
    
- Field types.
    
- Identifier formats.
    
- References to related entities.
    
- Ownership and universe relationships.
    
- Applicable domain rules.
    
- Schema or format versions.
    

Malformed data should produce a controlled failure and a useful diagnostic log.

CORE should not silently replace invalid data with arbitrary defaults when doing so could corrupt game state or conceal a serious problem.

As data structures evolve, CORE should track versions and define deliberate migration or compatibility behavior.

## 10. Data Ownership and Access

CORE must distinguish between data ownership, visibility, and permission to modify data.

Possible categories include:

- Private account data.
    
- Character-specific data.
    
- Shared universe data.
    
- Data visible to authorized universe participants.
    
- Data restricted to particular entities or roles.
    

The precise rules will be defined by the relevant game systems.

Sharing a seed should allow participants to resolve the same universe. It must not automatically expose private account information or bypass gameplay permissions.

## 11. External API Data

The future RESTful API will expose selected data through JSON responses.

Potential data includes character statistics, progression, business information, activity history, and other information useful for analysis or external tools.

API responses must be constructed through defined application interfaces rather than exposing raw internal storage files.

The API must enforce the same ownership, authorization, and privacy rules as the browser interface.

The API schema and available endpoints will be documented separately.

## 12. Open Questions

- What identifier format will be used?
    
- How will seeds be normalized and resolved?
    
- What is the final account schema?
    
- How will universe membership and character association work?
    
- Can accounts own characters in multiple universes?
    
- Which entities should be stored versus regenerated?
    
- How will schemas and generation algorithms be versioned?
    
- Which data may be shared through the REST API?
    
- How will conflicting updates to shared data be handled?
    

These decisions should be made before the corresponding features require permanent data formats.