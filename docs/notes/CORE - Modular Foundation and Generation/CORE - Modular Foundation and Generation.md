# CORE — Modular Foundation and Generation Framework

**Project:** CORE  
**Document Type:** Technical Architecture Specification  
**Version:** 0.1  
**Status:** Proposed — Initial Development Specification  
**Last Updated:** 2026-10-23

---

# 1. Purpose

This document defines the initial modular application framework and procedural generation architecture for CORE.

CORE is a browser-based science-fiction sandbox inspired by EVE Online, Astrox Imperium, Starfinder 1st Edition, and Traveller.

The project will use PHP, JSON, flat-file persistence, HTML, CSS, and JavaScript. Its architecture must support independently developed game systems, procedural universe generation, persistent gameplay, and future expansion without requiring the entire application to be rewritten whenever a new feature is introduced.

The initial development objective is to demonstrate that a small, functioning game framework can:

1. Initialize and run the CORE application.
    
2. Register and execute independent modules.
    
3. Validate data exchanged between modules.
    
4. Generate a reproducible universe from a seed.
    
5. Assign stable identifiers to generated entities.
    
6. Persist universe metadata and gameplay changes.
    
7. Introduce characters that reference entities within a generated universe.
    
8. Add gameplay systems that operate through documented interfaces.
    
9. Detect failures, report meaningful errors, and prevent silent data corruption.
    
10. Support future shared universes in which multiple players access the same persistent world.
    
11. Provide a foundation for a browser interface and a future RESTful JSON API.
    

The first implementation is a development foundation, not a complete game.

The framework must demonstrate extensibility before substantial gameplay complexity is introduced.

# 2. Project Objectives

## 2.1 Primary Objectives

The initial framework must establish the following capabilities.

### Modular architecture

Game systems must have defined responsibilities and documented interfaces.

New systems should be implementable without modifying the internal implementation of unrelated existing systems.

### Procedural generation

Universe content must be generated deterministically from a seed and a defined generator version.

The generation system must be testable independently of the browser interface.

### Data integrity

Data exchanged between systems must be validated.

Invalid input, missing entities, incompatible records, and failed persistence operations must not silently corrupt the game state.

### Persistent state

CORE must distinguish generated content from changes created during gameplay.

Regenerating a universe's procedural baseline must not silently erase persistent gameplay changes.

### Extensibility

The framework must accommodate future systems such as:

- Accounts and authentication.
    
- Characters and crew.
    
- Universes and star systems.
    
- Ships and fleets.
    
- Exploration and scanning.
    
- Mining and resource extraction.
    
- Industry and crafting.
    
- Businesses and commerce.
    
- Factions and politics.
    
- Missions and events.
    
- Economy and trade.
    
- Conflict and threats.
    
- External API integrations.
    

These systems do not all need to be implemented during the initial milestone.

### Testability

Each foundational component must be testable independently, while integration tests verify that the components work together.

## 2.2 Non-Goals for the Initial Milestone

The initial implementation will not attempt to deliver:

- A complete multiplayer game.
    
- Real-time multiplayer synchronization.
    
- A complete account management interface.
    
- A finished character progression system.
    
- A complete economy.
    
- Full mining, crafting, and business simulations.
    
- A comprehensive combat system.
    
- A finished 3D interface.
    
- The complete RESTful API.
    
- An elaborate plugin marketplace or third-party module ecosystem.
    

The architecture should anticipate future requirements without implementing speculative infrastructure prematurely.

# 3. Architectural Principles

## 3.1 Separation of Responsibilities

Every component must have a clearly defined responsibility.

For example:

- The generation system generates procedural content.
    
- The persistence system stores and retrieves data.
    
- The character system manages character-related rules and data.
    
- The universe system manages universe identity and access to universe state.
    
- The mining system implements resource extraction rules.
    
- Controllers coordinate HTTP requests.
    
- Views present information to the user.
    

The same business rules must not be independently reimplemented in multiple layers.

## 3.2 Explicit Module Contracts

Modules must communicate through documented interfaces and validated data structures.

A module must not depend unnecessarily on another module's internal classes, file paths, or storage implementation.

For example, the Mining module should request character information through an appropriate character service or interface. It should not open the character module's JSON files and independently interpret their internal structure.

## 3.3 Deterministic Generation

Procedural generation must be reproducible.

Given the same normalized seed, generator version, generation configuration, and algorithm definitions, the generator must produce the same baseline content.

Generation must not depend accidentally on the current time, the order in which unrelated modules happen to run, or unseeded random-number generators.

## 3.4 Stable Identity

Seeds and unique identifiers serve different purposes.

A seed determines procedural generation inputs.

A universe ID identifies a universe.

An entity ID identifies a specific entity within the game.

A seed must not be used as a universal substitute for entity identifiers.

## 3.5 Generated Baseline Versus Persistent State

Procedurally generated content and gameplay changes must be distinguishable.

The generator establishes the initial universe.

Persistent state records changes resulting from gameplay.

The two must be combined through defined rules when the application presents the current state of an entity.

## 3.6 Controlled Failure

Errors must be understandable and actionable.

Expected gameplay outcomes must be represented as ordinary operation results.

Unexpected technical failures must be logged with sufficient context to diagnose them.

The application must not silently replace invalid data with arbitrary defaults or continue after an operation has left game state inconsistent.

## 3.7 Incremental Development

Each implementation stage must deliver a functioning, testable result.

New architecture should be introduced when justified by concrete requirements or demonstrated problems.

The framework must remain understandable to a developer working on individual systems.

# 4. Overall Architecture

CORE will use an object-oriented PHP application organized around Model-View-Controller principles and independent game modules.

MVC describes how application requests and presentation are organized. The module architecture defines the boundaries between game systems and shared infrastructure.

These concepts complement one another but are not interchangeable.

## 4.1 Proposed Architectural Layers

|Layer|Responsibility|
|---|---|
|Presentation|HTML, CSS, JavaScript, browser interaction|
|HTTP and MVC|Request routing, controllers, responses, views|
|Application services|Coordinate operations and enforce use-case workflows|
|Domain and game modules|Implement game rules and entity behavior|
|Shared contracts|Define interfaces and data exchange requirements|
|Generation|Produce deterministic procedural content|
|Persistence|Load, validate, and store records|
|Infrastructure|Configuration, logging, error handling, and common utilities|
|Testing|Verify individual components and integrated behavior|

These are logical responsibilities. They do not all require separate servers, processes, or packages.

The initial implementation may run entirely within one PHP application.

## 4.2 Proposed Directory Structure

```text
CORE/
├── public/
│   ├── index.php
│   └── assets/
│       ├── css/
│       ├── js/
│       └── images/
│
├── app/
│   ├── Core/
│   │   ├── Application.php
│   │   ├── Router.php
│   │   ├── ModuleRegistry.php
│   │   ├── ServiceContainer.php
│   │   ├── Logger.php
│   │   └── ErrorHandler.php
│   │
│   ├── Contracts/
│   │   ├── ModuleInterface.php
│   │   ├── DataStoreInterface.php
│   │   ├── GeneratorInterface.php
│   │   └── ResultInterface.php
│   │
│   ├── Controllers/
│   ├── Models/
│   ├── Services/
│   ├── Validation/
│   └── Views/
│
├── modules/
│   ├── Universe/
│   │   ├── Module.php
│   │   ├── Models/
│   │   ├── Services/
│   │   ├── Contracts/
│   │   └── Schemas/
│   │
│   ├── Generation/
│   │   ├── Module.php
│   │   ├── Generators/
│   │   ├── Services/
│   │   └── Tests/
│   │
│   ├── Characters/
│   │   ├── Module.php
│   │   ├── Models/
│   │   ├── Services/
│   │   └── Schemas/
│   │
│   └── Mining/
│       ├── Module.php
│       ├── Services/
│       └── Schemas/
│
├── storage/
│   ├── universes/
│   ├── accounts/
│   ├── characters/
│   ├── activity/
│   └── locks/
│
├── config/
│   └── app.php
│
├── tests/
│   ├── Unit/
│   ├── Integration/
│   ├── Compatibility/
│   └── Fixtures/
│
├── logs/
│
├── composer.json
└── README.md
```

**Status:** Proposed structure.

The exact folder arrangement may change during implementation. Directories should be created when their responsibilities become necessary rather than populating every folder with empty classes.

The `public/` directory must be the web server's document root. Application source, configuration secrets, logs, and private storage must not be directly accessible over HTTP.

Composer may be used for PHP autoloading and dependency management. External libraries should be added only when they provide a justified benefit.

# 5. Core Framework Responsibilities

The core framework provides common capabilities used by multiple modules.

It must not become the place where all game logic accumulates.

## 5.1 Application Initialization

The application bootstrap must:

1. Load configuration.
    
2. Initialize autoloading.
    
3. Initialize logging and error handling.
    
4. Construct shared infrastructure services.
    
5. Register required modules.
    
6. Validate module dependencies.
    
7. Initialize the application.
    
8. Dispatch the incoming request through the HTTP layer.
    

Initialization failures must be reported clearly.

The application must not begin executing gameplay operations when required infrastructure has failed to initialize.

## 5.2 Module Registry

The module registry tracks the modules available to CORE.

It should be able to:

- Register modules.
    
- Detect duplicate registrations.
    
- Record module identity and version.
    
- Declare required dependencies.
    
- Verify required services or contracts.
    
- Reject invalid module configurations.
    
- Expose registered capabilities to the application.
    

A module should not be allowed to replace an existing module silently.

Module registration is initially an internal application mechanism. Runtime installation of arbitrary third-party plugins is not a requirement for the first milestone.

## 5.3 Service Container

A service container manages the construction and sharing of application services.

Examples include:

- Logger.
    
- Data store.
    
- Universe repository.
    
- Generator registry.
    
- Character service.
    
- Validation service.
    

Modules should receive the dependencies they require rather than constructing unrelated infrastructure independently.

The container must not become a global location for every piece of game state.

## 5.4 Logging and Error Handling

The framework must provide a consistent logging mechanism.

Logs should record useful information such as:

- Timestamp.
    
- Severity.
    
- Operation or request identifier.
    
- Module.
    
- Operation being performed.
    
- Relevant entity and universe IDs.
    
- Error category.
    
- Diagnostic message.
    
- Exception details when applicable.
    

Logs must not unnecessarily expose passwords, authentication tokens, private credentials, or shared-universe secrets.

Error handling must distinguish expected domain outcomes from unexpected technical failures.

# 6. Module Architecture

## 6.1 Module Responsibilities

Each module owns its domain rules and the data for which it is responsible.

A module should expose operations through documented services or interfaces.

Other modules may depend on those public contracts, but they must not depend on internal implementation details unless an explicit architectural decision permits it.

## 6.2 Initial Module Definitions

### Universe Module

Responsibilities:

- Create and resolve universe identities.
    
- Store universe metadata.
    
- Associate a universe with its seed or protected seed representation.
    
- Record the generator version and relevant generation configuration.
    
- Track generation status.
    
- Provide access to universe metadata through a documented interface.
    

It does not independently implement every procedural generator.

### Generation Module

Responsibilities:

- Normalize generation inputs.
    
- Derive deterministic random streams.
    
- Generate galaxy and star-system baseline data.
    
- Assign reproducible identifiers to generated entities.
    
- Record generator versions.
    
- Validate generation results.
    
- Support reproducibility tests.
    

It must not silently overwrite gameplay changes.

### Persistence Module

Responsibilities:

- Read and write records.
    
- Validate stored data.
    
- Enforce storage boundaries.
    
- Perform safe writes.
    
- Detect corruption and incompatible records.
    
- Manage concurrency controls where required.
    
- Return structured operation results.
    

Modules must not bypass the persistence boundary by directly editing unrelated modules' files.

### Characters Module

Responsibilities:

- Create character records.
    
- Validate character data.
    
- Maintain character-specific state.
    
- Associate characters with universes.
    
- Track the character's current location.
    
- Validate references to universe entities.
    
- Enforce character-related domain rules.
    

Account authentication and authorization will be developed separately, but the character model must be designed so ownership and access rules can be added.

### Mining Module

Responsibilities:

- Accept mining operations.
    
- Validate the character, location, and target resource.
    
- Apply mining rules.
    
- Request valid state changes through appropriate services.
    
- Produce structured results.
    
- Record successful operations where appropriate.
    

Mining is initially a demonstration module rather than a complete gameplay system.

## 6.3 Future Modules

The framework should eventually accommodate:

- Accounts.
    
- Authentication and Security.
    
- Ships and Fleets.
    
- Exploration.
    
- Scanning.
    
- Resources.
    
- Industry and Crafting.
    
- Businesses.
    
- Commerce.
    
- Economy.
    
- Factions.
    
- Missions.
    
- Conflict.
    
- Organizations.
    
- External API.
    

The existence of a proposed module does not mean it must be implemented immediately.

# 7. Module Contracts and Communication

## 7.1 Purpose

A module contract defines what a module requires and what it promises to provide.

Contracts prevent systems from relying on undocumented assumptions about another system's data.

For example, Mining should not assume that a character has a particular inventory structure simply because that structure exists in the current Characters implementation.

Instead, Mining should request the relevant information through a documented operation.

## 7.2 Contract Contents

Each public module contract should document:

1. Operation name.
    
2. Input structure.
    
3. Required fields.
    
4. Field types.
    
5. Identifier requirements.
    
6. Required permissions.
    
7. Domain rules.
    
8. Output structure.
    
9. Expected failure outcomes.
    
10. Possible technical failures.
    
11. Version and compatibility requirements.
    

## 7.3 Example Contract: Character Lookup

Illustrative input:

```json
{
  "character_id": "character_example_001",
  "requesting_module": "Mining"
}
```

Illustrative successful result:

```json
{
  "status": "success",
  "data": {
    "character_id": "character_example_001",
    "universe_id": "universe_example",
    "location_id": "system_example_001"
  },
  "errors": []
}
```

This example illustrates the data exchange contract. It does not prescribe a final PHP class or require that every internal service serialize its results to JSON.

Internally, PHP objects or typed result classes may be more appropriate. JSON is the external representation and the chosen persistent data format.

## 7.4 Contract Validation

Before acting on data from another module, the receiving component must verify the assumptions relevant to its operation.

For example, a mining operation must establish that:

- The character exists.
    
- The character belongs to the intended universe.
    
- The character is eligible to perform the operation.
    
- The target resource exists.
    
- The target belongs to the expected universe or location.
    
- The requested quantity is valid.
    
- The operation is authorized.
    

A valid JSON document is not necessarily valid game data.

Validation must include both structural requirements and domain rules.

## 7.5 Dependency Direction

Modules should depend on stable contracts rather than concrete storage implementations.

For example:

```text
Mining
  |
  v
Character Contract
  |
  v
Characters Service
  |
  v
Persistence Interface
```

This is a conceptual dependency diagram, not a required implementation diagram.

The exact dependency graph should be determined by the operations each module needs.

Circular module dependencies should be avoided. If two systems require one another's internal implementation, their responsibilities or contracts should be reconsidered.

# 8. Identity and Identifier Architecture

## 8.1 Seeds Are Not Entity IDs

A seed is an input to procedural generation.

A unique ID identifies an entity.

These values serve different purposes and must be modeled separately.

CORE will require identifiers for entities such as:

- Accounts.
    
- Characters.
    
- Universes.
    
- Star systems.
    
- Stars.
    
- Planets.
    
- Celestial bodies.
    
- Ships.
    
- Resources.
    
- Businesses.
    
- Stations.
    
- Missions.
    
- Activities.
    

The complete list will expand as systems are implemented.

## 8.2 Persistent Entity IDs

Persistent entities must receive identifiers that remain stable for their intended lifetime.

Identifiers must not depend on mutable display names.

Changing a character's name should not change the character ID.

Likewise, changing a business name should not invalidate references to that business.

## 8.3 Procedural Entity IDs

Generated entities require reproducible identifiers.

A possible approach is to derive an entity ID from:

- Universe identity.
    
- Entity type.
    
- Generator version or a stable generation namespace.
    
- A deterministic generation path or entity index.
    

The exact encoding remains undecided.

The important requirement is that an unchanged generated entity receives the same identifier when the same generation rules are used.

Generator changes that alter entity identity require an explicit compatibility strategy.

## 8.4 Identifier Format

The final identifier format remains an open decision.

Candidates include:

- UUIDs for persistent entities.
    
- Namespaced deterministic identifiers for generated entities.
    
- Opaque identifiers with a type prefix.
    

The selected scheme must balance reproducibility, collision resistance, readability for debugging, and storage simplicity.

# 9. Procedural Generation Architecture

## 9.1 Purpose

The generation system produces the initial data of a universe from a defined set of generation inputs.

It must be independent of the browser presentation layer and reusable by other application services.

The first generator produces a modest galaxy suitable for inspecting and testing the architecture.

## 9.2 Generation Inputs

A generation operation may depend on:

- Normalized universe seed.
    
- Universe generation configuration.
    
- Generator version.
    
- Relevant algorithm versions.
    
- Explicit generation parameters.
    

Any value that affects output must be represented in the generation inputs or fixed by the identified generator version.

The generator must not depend on hidden mutable global state.

## 9.3 Deterministic Randomness

The generation system must use a reproducible pseudorandom-number generation strategy.

The initial implementation should define:

- Seed normalization rules.
    
- Seed-to-random-stream derivation.
    
- Algorithm version.
    
- Subsystem random-stream derivation.
    
- Generation order and dependency rules.
    

Where practical, separate random streams should be derived for different generation domains.

For example:

```text
Universe Seed
    |
    +-- Galaxy Layout Stream
    |
    +-- Stellar Properties Stream
    |
    +-- Star System Stream
    |
    +-- Planet Generation Stream
```

This structure is conceptual.

Its purpose is to prevent an unrelated generator change from unnecessarily shifting every subsequent random result.

For example, adding a new planet property should not automatically rearrange the galaxy if the galaxy layout uses an independent, stable random stream.

## 9.4 Determinism Requirements

The following must be reproducible for the same declared generation inputs:

- Generated entity identifiers.
    
- Galaxy layout.
    
- Star positions.
    
- Generated stellar properties.
    
- Generated system relationships.
    
- Other baseline content covered by the generator version.
    

If generation is parallelized in the future, the result must not depend on the order in which concurrent tasks finish.

## 9.5 Initial Galaxy Generator

The first generator should produce a small but meaningful dataset.

A proposed initial test configuration is:

- Approximately 100–1,000 stars.
    
- Deterministic positions.
    
- Stable star identifiers.
    
- A small set of stellar classifications.
    
- Associated star-system records.
    
- Consistent universe and system relationships.
    

This is a development configuration, not a final gameplay requirement.

The generator should initially prioritize correctness and reproducibility over astronomical realism.

## 9.6 Star Systems

The universe should distinguish between galaxy-level entities and star-system contents.

A star system can eventually contain:

- One or more stars.
    
- Planets.
    
- Moons.
    
- Asteroid belts.
    
- Resource deposits.
    
- Stations.
    
- Settlements.
    
- Other generated or constructed entities.
    

Only the fields necessary for the initial demonstration need to be implemented.

The data model should allow additional entity types to be introduced without requiring every existing system to understand their complete internal structures.

## 9.7 Generator Versioning

Every generated universe must record which generation rules produced its baseline.

At minimum, the design must account for:

- Generator version.
    
- Generation configuration version where applicable.
    
- Seed representation or protected seed reference.
    
- Generation status.
    
- Relevant schema versions.
    

A future generator version may produce a different universe from the same seed.

That change must be intentional and visible rather than silently treated as an unchanged universe.

The initial prototype must not attempt automatic migration of every future generator version. It must, however, establish enough metadata to identify which version generated a dataset.

# 10. Universe Identity and Shared Universes

## 10.1 Universe Identity

CORE must distinguish the seed used to generate a universe from the identity of the universe itself.

A seed-resolution process must determine which universe dataset a player is attempting to access.

The same shared seed must resolve to the same universe identity under the chosen normalization and resolution rules.

## 10.2 Shared Universe State

When multiple players share a universe, they must access the same persistent universe state.

For example, if one character extracts resources from an asteroid, another character in that universe must observe the resulting change.

The application must not generate a separate, independent asteroid state for each player merely because each player's client uses the same seed.

## 10.3 Security and Access

The current design treats a shared seed as a secret phrase that participants use to identify or access the same universe.

The precise access-control model remains unresolved.

The implementation must not assume that knowledge of a seed automatically grants unlimited permission to perform every operation.

Authentication, membership, ownership, and authorization are separate concerns.

Seed normalization must be defined carefully so that the same intended seed resolves consistently without accidentally merging distinct universes.

## 10.4 Initial Implementation Scope

The first milestone needs only enough universe resolution to demonstrate:

1. Creation of a universe.
    
2. Recording its identity and generation metadata.
    
3. Resolution of that universe from its seed.
    
4. Loading its generated baseline.
    
5. Loading and applying its persistent state.
    

Full multiplayer access control can be implemented later.

# 11. Data Architecture and Persistence

## 11.1 Flat-File JSON Storage

The initial implementation will use JSON files as the persistent data format.

A proposed storage layout is:

```text
storage/
├── universes/
│   └── {universe_id}/
│       ├── metadata.json
│       ├── baseline/
│       │   ├── galaxy.json
│       │   └── systems/
│       ├── state/
│       │   ├── resources.json
│       │   └── entities.json
│       ├── activity/
│       └── locks/
│
├── accounts/
├── characters/
└── logs/
```

This is a proposed logical structure, not a finalized storage schema.

The actual number and size of files must be guided by access patterns, dataset size, and the performance of the persistence implementation.

The architecture should avoid both extremes:

- One enormous JSON document that must be rewritten for every small change.
    
- Excessive fragmentation that makes every operation require many unnecessary file accesses.
    

## 11.2 Storage Boundaries

Modules must use documented persistence services or repositories.

The persistence layer is responsible for safe file access and storage-level validation.

Domain modules remain responsible for domain-specific rules.

For example:

- Persistence verifies that a record can be safely read and written.
    
- Characters validates character-specific constraints.
    
- Universe validates universe-specific relationships.
    
- Mining validates extraction rules.
    

These responsibilities should not be duplicated unnecessarily.

## 11.3 Safe Writes

Writing JSON to disk must not expose partially written records as valid state.

The initial persistence implementation should use a safe-write strategy appropriate to the deployment environment, such as:

1. Serialize the complete replacement document.
    
2. Write it to a temporary file in the same filesystem.
    
3. Verify that the write completed.
    
4. Flush where appropriate.
    
5. Atomically replace the destination where supported.
    
6. Report failure without treating the operation as successful.
    

Atomic file replacement protects against certain partial-write failures, but it does not by itself solve concurrent updates or multi-file transactions.

Those require additional safeguards.

## 11.4 Concurrent Access

Even if CORE initially runs as a single-player application, its architecture must not assume that only one operation can access a file at a time.

Concurrent HTTP requests can occur within a single-player deployment.

The persistence design must therefore consider:

- File locking.
    
- Lost updates.
    
- Conflicting writes.
    
- Multi-record operations.
    
- Recovery after interrupted operations.
    

The initial implementation should establish a locking and update strategy for mutable records.

If a gameplay operation changes multiple records, the framework must define how it avoids leaving them inconsistent when a later write fails.

## 11.5 Persistence and Generation Separation

The generation system must not overwrite persistent gameplay state when generating or loading a universe.

The current universe should be resolved conceptually as:

**Current universe = generated baseline + applicable persistent changes**

The implementation must define the rules for applying persistent changes to baseline entities.

A persistent change referencing a missing or incompatible generated entity must produce a diagnosable condition rather than being silently ignored.

## 11.6 Schema Versioning

Persistent records must contain enough version information to identify their expected structure.

Schema versioning is distinct from generator versioning.

A schema version describes how data is represented.

A generator version describes how procedural content is produced.

These versions may change independently.

Automatic migration strategies remain an open decision, but the initial architecture must make incompatible records detectable.

# 12. Character Integration

## 12.1 Purpose

Characters provide the first test of whether the framework can add persistent, player-controlled entities to a generated universe.

The initial character system should be intentionally small.

## 12.2 Character Record

An illustrative character record:

```json
{
  "schema_version": 1,
  "id": "character_example_001",
  "universe_id": "universe_example",
  "name": "Test Character",
  "location_id": "system_example_001"
}
```

This is an example, not a finalized character schema.

## 12.3 Character Requirements

The character module must demonstrate that it can:

- Create a character.
    
- Assign a stable identifier.
    
- Associate the character with a universe.
    
- Validate the referenced universe.
    
- Validate the initial location.
    
- Persist the character.
    
- Retrieve the character.
    
- Reject invalid relationships.
    
- Operate without modifying the internal implementation of the generation module.
    

## 12.4 Character and Universe Boundaries

Character-specific state must be separated from shared universe state.

A character's name and personal progression belong to character data.

The remaining resources in a shared asteroid belong to universe state.

A character's location references an entity in the universe rather than embedding an independent copy of the entire system.

The precise division of inventory, ships, equipment, and ownership records will be defined when those systems are implemented.

# 13. Demonstration Gameplay Module: Mining

## 13.1 Purpose

Mining is the first proposed gameplay module used to demonstrate that a new system can interact with existing modules through contracts.

It should remain small enough to test thoroughly.

## 13.2 Initial Mining Operation

A minimal mining operation may:

1. Receive a character ID.
    
2. Receive a target resource or asteroid ID.
    
3. Receive a requested extraction quantity.
    
4. Resolve the character through the Characters service.
    
5. Resolve the target through the relevant universe services.
    
6. Verify universe and location consistency.
    
7. Validate permissions and extraction rules.
    
8. Apply the resource change through the appropriate state-management service.
    
9. Persist the resulting state.
    
10. Return a structured result.
    

The first version does not require a complete mining skill system, ship system, equipment system, or economic simulation.

## 13.3 Failure Outcomes

Expected outcomes may include:

- Character not found.
    
- Target not found.
    
- Target belongs to a different universe.
    
- Character is in the wrong location.
    
- Requested quantity is invalid.
    
- Resource quantity is insufficient.
    
- Operation is not authorized.
    

These should be represented as structured domain results.

Unexpected storage failures must be handled separately.

## 13.4 Consistent State Changes

The framework must define how the mining operation remains consistent if persistence fails.

For example, it must not permanently reduce an asteroid's resources while reporting that no mining operation occurred and failing to record the resulting extraction.

The initial implementation must use an appropriate transaction or recovery strategy for its chosen storage layout.

# 14. Common Operation Results

Modules should return predictable results for operations that can succeed or fail.

A conceptual result structure is:

```json
{
  "status": "success",
  "data": {},
  "errors": []
}
```

An error result might be:

```json
{
  "status": "failure",
  "data": null,
  "errors": [
    {
      "code": "TARGET_NOT_FOUND",
      "message": "The requested target does not exist."
    }
  ]
}
```

These examples illustrate the logical contract. The final PHP implementation may use typed result objects and serialize them into JSON at the HTTP or API boundary.

A result contract should define:

- Success status.
    
- Expected domain failure status.
    
- Returned data.
    
- Structured error information.
    
- Correlation or request ID where appropriate.
    
- Any relevant operation metadata.
    

HTTP status codes belong to the HTTP boundary. Internal service results should not depend unnecessarily on HTTP-specific concepts.

The framework should not require every service to return an HTTP response object.

# 15. Validation and Error Handling

## 15.1 Validation Layers

CORE must validate data at appropriate boundaries.

### Input validation

Verify the structure and basic types of incoming requests.

### Schema validation

Verify required fields, field types, and record versions.

### Referential validation

Verify that referenced entities exist and belong to the expected scope.

### Domain validation

Verify that the operation is legal under the rules of the relevant game system.

### Persistence validation

Verify that stored records can be safely read, parsed, and updated.

These layers serve different purposes and should not be collapsed into one generic check.

## 15.2 Expected Errors

Examples include:

- Invalid character ID.
    
- Unknown universe.
    
- Invalid target.
    
- Insufficient resources.
    
- Incompatible operation request.
    

Expected failures must not automatically be treated as application crashes.

## 15.3 Unexpected Errors

Examples include:

- Malformed stored JSON.
    
- Permission failure during a write.
    
- Failed file replacement.
    
- Missing required service.
    
- Unhandled programming error.
    
- Incompatible persisted data.
    

Unexpected errors must produce diagnostic logs and a controlled failure response.

## 15.4 Exception Handling

Exceptions should be caught at meaningful boundaries.

The framework should not indiscriminately catch every exception and continue running.

A failure must not be converted into an apparent success simply to keep the application running.

When an operation fails after changing state, the framework must follow a defined recovery strategy.

# 16. Universe Development Workbench

## 16.1 Purpose

The first browser interface is a development workbench for inspecting the data produced by CORE.

It is not the final player interface.

Its purpose is to make the generation framework observable and testable.

## 16.2 Initial Features

The workbench should eventually provide:

- Seed entry.
    
- Universe creation or resolution.
    
- Generator version display.
    
- Generation status.
    
- Galaxy map visualization.
    
- Star selection.
    
- Star-system inspection.
    
- Generated entity details.
    
- Persistent state inspection.
    
- Error and validation feedback.
    
- Reproducibility test results.
    

## 16.3 Galaxy Map

The initial galaxy map may use a simple two-dimensional HTML/JavaScript visualization.

It should display generated star positions and allow individual stars to be selected.

A lightweight rendering approach is sufficient for the initial milestone.

The framework must not depend on a particular rendering engine.

Future low-poly graphics, GLB models, SVG assets, mouse controls, WASD movement, and extended keyboard mappings must be able to use the same underlying universe and entity data.

## 16.4 Simulation and Rendering Separation

The authoritative universe state must reside in the application and persistence layers.

The browser visualizes that state.

Changing the map rendering must not change procedural generation results or gameplay rules.

The same underlying data should be usable by future interfaces without rewriting the generator.

# 17. Testing Strategy

Testing is a required part of the foundation, not a final development activity.

## 17.1 Unit Tests

Unit tests should verify individual components without requiring the full application.

Examples:

- Seed normalization.
    
- Identifier derivation.
    
- Random-stream determinism.
    
- Generator output.
    
- Schema validation.
    
- Character validation.
    
- Resource extraction rules.
    
- Result construction.
    

## 17.2 Integration Tests

Integration tests should verify interactions between components.

Examples:

- Universe creation through the application service.
    
- Generation followed by persistence.
    
- Character creation referencing a generated system.
    
- Mining updating persistent universe state.
    
- Loading a universe after an application restart.
    

## 17.3 Compatibility Tests

Compatibility tests should establish that existing modules continue to work when a new module is added.

For example:

1. Generate a universe.
    
2. Create a character in that universe.
    
3. Record the expected universe and character state.
    
4. Add and register Mining.
    
5. Run the existing universe and character tests.
    
6. Execute a mining operation.
    
7. Verify that mining changed the intended resource state.
    
8. Verify that unrelated records remained unchanged.
    

The framework should detect missing dependencies and incompatible contracts during initialization or testing rather than failing unpredictably during gameplay.

## 17.4 Determinism Tests

Tests must compare generated results using the same declared inputs.

They should verify:

- Identical seeds produce identical baseline content.
    
- Repeated generation is independent of unrelated runtime state.
    
- Entity IDs remain stable under unchanged generation rules.
    
- Generation order does not accidentally affect unrelated output.
    
- A different seed can produce a different baseline.
    
- Persistent changes are not erased by a baseline regeneration operation.
    

Where byte-for-byte comparisons are used, serialization ordering must be controlled. Otherwise, compare canonicalized data structures.

## 17.5 Persistence Tests

Tests should verify:

- Valid records can be written and retrieved.
    
- Invalid JSON is detected.
    
- Failed writes are reported.
    
- Existing data is not silently truncated.
    
- Concurrent updates follow the defined locking strategy.
    
- Interrupted operations do not leave silently inconsistent state.
    
- Schema incompatibilities are detected.
    
- Persistent state survives an application restart.
    

## 17.6 Regression Tests

Every bug discovered in a foundational component should produce a test where practical.

The purpose is to prevent later module additions from reintroducing the same failure.

# 18. Development Milestones

## Milestone 1: Application Bootstrap

Deliverables:

- PHP application starts successfully.
    
- Configuration loading works.
    
- Autoloading is configured.
    
- A basic HTTP route works.
    
- Logging and error handling are initialized.
    
- Automated tests can execute.
    

**Acceptance criterion:** The application can start and process a basic request without depending on the universe generator or any gameplay module.

## Milestone 2: Modular Framework

Deliverables:

- Module registration.
    
- Module identity and version metadata.
    
- Basic dependency declarations.
    
- Shared contracts.
    
- Service construction and dependency injection.
    
- Duplicate-module and missing-dependency detection.
    

**Acceptance criterion:** A small demonstration module can be registered and executed through the framework without modifying unrelated framework components.

## Milestone 3: Data and Persistence

Deliverables:

- JSON reading and writing.
    
- Data validation.
    
- Record versioning.
    
- Safe-write strategy.
    
- Structured operation results.
    
- Logging for storage failures.
    

**Acceptance criterion:** A valid record can be saved and retrieved, while malformed data and failed writes produce controlled, diagnosable failures.

## Milestone 4: Universe Identity and Seed Services

Deliverables:

- Seed normalization rules.
    
- Universe identity creation.
    
- Seed-to-universe resolution.
    
- Generator metadata.
    
- Universe metadata persistence.
    

**Acceptance criterion:** Repeated resolution of the same normalized seed follows the defined identity rules.

## Milestone 5: Procedural Generation

Deliverables:

- Versioned generation inputs.
    
- Deterministic random streams.
    
- Stable generated entity IDs.
    
- Initial galaxy generator.
    
- Star and star-system records.
    
- Generation validation.
    

**Acceptance criterion:** The same generation inputs produce the same baseline content and entity IDs.

## Milestone 6: Development Workbench

Deliverables:

- Seed input.
    
- Universe generation.
    
- Galaxy map.
    
- Star selection.
    
- System inspection.
    
- Generation metadata display.
    

**Acceptance criterion:** A developer can generate and inspect a universe through the browser without editing JSON files manually.

## Milestone 7: Character Module

Deliverables:

- Character creation.
    
- Character persistence.
    
- Universe association.
    
- Location validation.
    
- Character retrieval.
    

**Acceptance criterion:** A character can be created and associated with a generated star system through documented interfaces, without changing the generation module's internal implementation.

## Milestone 8: Mining Demonstration

Deliverables:

- Mining request.
    
- Character and target validation.
    
- Resource extraction rules.
    
- Persistent resource changes.
    
- Structured operation results.
    
- Failure handling.
    

**Acceptance criterion:** A valid mining operation changes the intended resource state, invalid operations fail safely, and existing universe and character tests continue to pass.

## Milestone 9: Foundation Review

Deliverables:

- Full regression test run.
    
- Determinism verification.
    
- Persistence and recovery tests.
    
- Module dependency review.
    
- Updated architecture documentation.
    
- Recorded technical decisions.
    

**Acceptance criterion:** The framework demonstrates reproducible generation, reliable persistence, and the ability to add a gameplay module without silently breaking existing functionality.

# 19. Future Compatibility

The initial framework must leave room for future development without prematurely implementing every feature.

## 19.1 Accounts and Authentication

Account creation will initially require a username and password, with email optional.

Authentication and account security can be implemented as a separate module, but the architecture must anticipate ownership, authorization, and private account data.

Passwords must be stored using appropriate password hashing.

## 19.2 Shared Universes

The architecture must support multiple characters accessing the same universe identity and persistent universe state.

The initial prototype can simulate this behavior without implementing real-time multiplayer.

## 19.3 RESTful JSON API

A future RESTful API will expose selected game data for external analysis, dashboards, feeds, and tools.

It should use the same application services and domain rules as the browser interface.

It must not bypass validation, persistence safeguards, or authorization.

The initial API can be read-only; write operations and their permission model remain to be decided.

## 19.4 Future Rendering

Future 3D rendering and movement controls must consume game data through defined interfaces.

The simulation and persistence layers must not depend on a particular browser rendering implementation.

## 19.5 Additional Gameplay Modules

Mining should establish a pattern that can later support crafting, businesses, commerce, ships, factions, missions, and other systems.

These modules may depend on shared capabilities, but their internal implementations should remain separate.

# 20. Development Standards

The following standards are proposed for the initial implementation.

### PHP

- Use object-oriented PHP.
    
- Use MVC for request handling and presentation.
    
- Use explicit interfaces where they establish meaningful module contracts.
    
- Use dependency injection for shared services.
    
- Keep domain rules out of controllers.
    
- Avoid unnecessary global state.
    
- Use Composer autoloading where appropriate.
    

### Data

- Use JSON for persistent records.
    
- Validate data before relying on it.
    
- Include schema-version information where needed.
    
- Reference entities by stable IDs rather than duplicating entire records.
    
- Distinguish generated baseline data from persistent gameplay changes.
    
- Record generator versions for generated universes.
    

### Error Handling

- Return structured results for expected operation outcomes.
    
- Log unexpected technical failures.
    
- Never silently treat invalid data as valid.
    
- Do not report success when persistence has failed.
    
- Protect game state against partial operations.
    

### Security

- Keep private storage outside the public web root.
    
- Never store plaintext passwords.
    
- Do not log credentials or secrets unnecessarily.
    
- Enforce authorization at the appropriate application boundary.
    
- Treat client-submitted IDs and data as untrusted input.
    

### Testing

- Write unit tests for foundational logic.
    
- Write integration tests for module interactions.
    
- Maintain regression tests.
    
- Verify determinism explicitly.
    
- Test persistence failures as well as successful operations.
    

# 21. Acceptance Criteria for the Initial Framework

The initial framework will be considered successful when all of the following are demonstrated:

-  CORE starts as a PHP application.
    
-  The application has a functioning MVC request path.
    
-  Modules can be registered through a defined mechanism.
    
-  Module dependencies and missing services can be detected.
    
-  Module contracts specify expected inputs and outputs.
    
-  JSON records can be validated, stored, and retrieved.
    
-  Failed writes do not silently report success.
    
-  A universe can be created from a seed.
    
-  The universe has a stable identity under the defined resolution rules.
    
-  The generator records its version.
    
-  The same generation inputs produce the same baseline.
    
-  Generated entities have reproducible IDs.
    
-  The galaxy can be inspected through a browser interface.
    
-  A character can reference a generated universe entity.
    
-  A Mining module can be added and execute a valid operation.
    
-  Invalid mining operations produce controlled results.
    
-  Persistent resource changes survive an application restart.
    
-  Regenerating baseline data does not silently erase persistent changes.
    
-  Adding Mining does not silently break Universe Generation or Characters.
    
-  Logs provide useful information when failures occur.
    

# 22. Open Design Questions

These questions remain unresolved and should be addressed when they become relevant to implementation.

## Identity

- What identifier formats should CORE use for persistent entities?
    
- What deterministic identifier scheme should generated entities use?
    
- How should seed normalization work?
    
- Should universe IDs be derived from seeds or independently generated and mapped to them?
    

## Generation

- Which pseudorandom-number generation algorithm should be used?
    
- How should independent generation streams be derived?
    
- What should happen when generation rules change?
    
- How much generated content should be stored explicitly versus regenerated when needed?
    
- How should generation configuration and algorithm versions be represented?
    

## Modules

- What is the minimum required module interface?
    
- How should module versions and contract compatibility be declared?
    
- Which module dependencies should be mandatory?
    
- When should modules communicate synchronously versus through recorded events?
    

## Persistence

- How should flat-file locking and concurrent writes be implemented?
    
- How should multi-record operations recover from partial failure?
    
- When should the project move from flat files to a database?
    
- What migration strategy should be used for incompatible schemas?
    

## Shared Universes

- How will shared seeds resolve to universe records?
    
- How will membership and authorization work?
    
- How will simultaneous modifications be coordinated?
    
- How will persistent changes remain compatible with newer generator versions?
    

## API

- Which records will be exposed through the initial API?
    
- Will the API be read-only initially?
    
- How will clients authenticate and receive authorization?
    
- What versioning strategy will the API use?
    

## Development Environment

- Where will the initial development instance run?
    
- How will the development environment be separated from production services?
    
- Which PHP version and testing tools will be selected?
    

# 23. Immediate Next Steps

Implementation should begin with the smallest working foundation.

1. Establish the PHP development environment.
    
2. Create the application bootstrap and basic HTTP route.
    
3. Add autoloading, configuration, logging, and error handling.
    
4. Define the minimum module contract and registration mechanism.
    
5. Implement the persistence interface and JSON storage service.
    
6. Add tests for registration, validation, and persistence.
    
7. Implement seed normalization and deterministic generation services.
    
8. Generate a small galaxy and verify reproducibility.
    
9. Build the initial universe inspection workbench.
    
10. Add Characters as the first persistent game-entity module.
    
11. Add Mining as the first demonstration gameplay module.
    
12. Run compatibility, determinism, persistence, and regression tests.
    

The implementation should advance only when each stage produces a working and testable result.

# 24. Final Architectural Goal

CORE is intended to become a large procedural science-fiction sandbox composed of independent but interoperable game systems.

The purpose of the initial framework is to establish the mechanisms that make that expansion practical:

- Consistent identity.
    
- Reproducible generation.
    
- Defined module contracts.
    
- Validated data exchange.
    
- Reliable persistence.
    
- Controlled failure.
    
- Observable application behavior.
    
- Automated compatibility testing.
    

The first universe generator is not the final objective.

**The objective is to prove that CORE can generate a universe, preserve its state, introduce characters, and accept new gameplay systems without requiring unrelated systems to be rewritten.**

Once that foundation works, additional game mechanics can be introduced incrementally, using the same architectural principles and expanding the framework only when real requirements justify it.