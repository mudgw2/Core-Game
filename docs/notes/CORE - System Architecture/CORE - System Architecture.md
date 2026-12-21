# CORE — System Architecture

**Status:** Proposed  
**Project:** CORE  
**Last updated:** 2026-10-23

## 1. Purpose

CORE is a browser-based science-fiction game built around a modular, object-oriented PHP backend.

Its architecture must support independently developed game systems, procedural universe generation, persistent game data, and future expansion.

The initial objective is to establish a flexible server backbone before implementing the full range of gameplay mechanics.

The architecture should allow individual systems to be developed, tested, maintained, and expanded without requiring unrelated systems to be rewritten.

## 2. Architectural Principles

- **Model-View-Controller (MVC):** Organize the web application into models, views, and controllers with distinct responsibilities.
    
- **Object-oriented PHP:** Represent game entities, services, and domain behavior using appropriate classes and interfaces.
    
- **Modular systems:** Divide game functionality into modules with defined responsibilities.
    
- **Unique identification:** Use unique identifiers to distinguish accounts, characters, universes, and other game entities.
    
- **Seeded universe identity:** Allow players to share a universe through a common secret seed.
    
- **Shared universe state:** Associate persistent activities with the appropriate universe so participants can encounter the same changes.
    
- **Account security:** Separate authentication and account-management responsibilities from gameplay systems.
    
- **Data validation:** Validate data at application boundaries and between modules.
    
- **Defensive error handling:** Handle failures predictably and produce useful diagnostic logs.
    
- **RESTful API:** Plan for external access to authorized game data through JSON-based endpoints.
    
- **Incremental development:** Build and test the server backbone before expanding into complex gameplay.
    
- **Extensibility:** Accommodate future game systems, interfaces, and integrations.
    

## 3. High-Level Architecture

CORE will be organized into logical layers.

### 3.1 Browser Interface

**Technologies:** HTML, CSS, JavaScript.

Responsibilities:

- Display the game interface.
    
- Collect and submit player input.
    
- Present game state returned by the server.
    
- Support account registration and login.
    
- Guide new players through character creation and universe selection.
    
- Display maps, character information, inventory, businesses, and other gameplay information.
    
- Eventually support low-poly graphics and 3D assets such as GLB models, alongside SVG-based graphics where appropriate.
    
- Support mouse, keyboard, and potentially WASD controls.
    

The browser interface should not independently determine authoritative game outcomes. The server remains responsible for validating actions and applying game rules.

### 3.2 HTTP and MVC Layer

**Technology:** PHP.

The MVC layer handles communication between clients and the application.

**Controllers**

- Receive HTTP requests.
    
- Validate request structure and required inputs.
    
- Invoke application services.
    
- Translate service outcomes into suitable responses.
    

**Models**

- Represent domain concepts and their associated rules.
    
- Provide structures for working with game entities and state.
    
- Help maintain domain consistency.
    

**Views**

- Present information to the player.
    
- Render HTML or other appropriate interface output.
    

The architecture should also accommodate JSON responses for JavaScript-driven interactions and future API clients.

Controllers should not contain the entire implementation of gameplay systems.

### 3.3 Application Services

Application services coordinate operations involving one or more modules.

Examples include:

- Registering a new account.
    
- Creating a character.
    
- Resolving a selected universe.
    
- Entering a universe.
    
- Establishing a business.
    
- Processing a mining or crafting operation.
    
- Retrieving game information for an external API request.
    

Services coordinate operations while leaving individual modules responsible for their own domain rules.

### 3.4 Game Modules

CORE will contain independent modules for major areas of functionality.

|Module|Responsibility|
|---|---|
|Accounts|Account records and account lifecycle|
|Authentication and Security|Login, password verification, sessions, and access control|
|Characters|Character identity, attributes, progression, and ownership|
|Universes|Universe identity, seed association, and universe-level context|
|Procedural Generation|Deterministic generation of universe content|
|Star Systems|Star systems and associated entities|
|Mining|Resource extraction and related rules|
|Crafting|Creation and transformation of items and materials|
|Businesses|Business ownership and operations|
|Economy|Currency, trade, markets, and economic interactions|
|Persistence|Saving and retrieving game state|
|API|External JSON access to authorized game data|

This is an initial architectural direction, not a finalized module list.

Accounts and authentication are related but distinct responsibilities. Account management handles account records and lifecycle, while authentication and security handle verifying identity and controlling access.

They may be implemented as separate modules or as closely related components, depending on the needs of the initial implementation.

### 3.5 Shared Infrastructure

Common infrastructure may include:

- Configuration management.
    
- Data access and storage interfaces.
    
- Input and domain-data validation.
    
- Error and exception handling.
    
- Structured logging.
    
- Identifier generation and validation.
    
- Seed handling and deterministic random generation.
    
- Shared response and result structures.
    
- Authorization services.
    
- API response formatting.
    

Shared infrastructure should provide common capabilities without becoming a place where all game logic accumulates.

### 3.6 Storage

The initial implementation will use JSON and flat-file storage.

Storage should be accessed through defined interfaces rather than allowing every module to manipulate arbitrary files directly.

The storage architecture must keep account information appropriately separate from shared universe state.

It should also allow the storage implementation to evolve without forcing every gameplay module to be rewritten.

## 4. New Player Lifecycle

The initial account and character workflow is expected to be:

1. A user registers an account with a username and password.
    
2. The user may optionally provide an email address.
    
3. CORE creates the account and assigns it a unique account ID.
    
4. The user creates their first character.
    
5. The user chooses a universe or supplies a seed to access a shared universe.
    
6. CORE resolves the selected seed to the appropriate universe identity.
    
7. CORE creates or associates the character with the selected universe according to the game's rules.
    
8. The character enters the universe and begins play.
    

The exact relationship between universe creation, universe selection, and seed assignment remains to be defined.

For example, CORE may generate a new seed for a newly created universe and provide it to the account holder, while allowing a player to enter an existing universe using a seed shared by another player.

The account should provide a place for the player to view or retrieve their universe seed or seeds, according to the eventual account and universe model.

## 5. Account Security

Account security is a distinct system and may be developed after the initial game backbone.

However, the architecture must anticipate it from the beginning.

Security responsibilities include:

- Account registration.
    
- Secure password storage and verification.
    
- Login and logout.
    
- Session management.
    
- Access control.
    
- Protection against unauthorized account and character access.
    
- Authorization of sensitive game operations.
    
- Appropriate handling of optional email information.
    

Passwords must never be stored as plaintext.

The application should not rely on a username, character ID, universe seed, or other user-supplied identifier alone as proof of authorization.

Security checks should occur at the appropriate application boundaries, even when the underlying gameplay modules are developed separately.

## 6. Module Interaction

Game systems must use defined interfaces to obtain information and functionality from other systems.

For example, the Businesses module may need to determine whether a character can operate a business.

The intended interaction is:

1. Businesses requests the required character information.
    
2. Characters retrieves and validates the relevant data.
    
3. Characters returns a documented result.
    
4. Businesses validates the result and applies its own rules.
    
5. The operation succeeds or fails in a controlled manner.
    
6. Relevant failures are logged with sufficient diagnostic context.
    

Modules should not assume that another module will always return valid data.

Module contracts should define inputs, outputs, expected failures, permissions, identifiers, and any guarantees about persistent changes.

## 7. Identity and Data Scope

CORE must distinguish between identity, ownership, and access.

### Accounts

An account identifies a player and holds account-specific information.

### Characters

A character has a unique ID and a relationship to its owning account and universe context.

### Universes

A universe has a unique internal ID and an associated seed.

Players using the same shared seed should resolve to the same universe identity and shared universe dataset.

### Shared Universe Activity

Activities that change shared universe state must be persisted against the relevant universe and affected entities.

Private account information must remain separate from shared universe data.

### Authorization

A valid entity ID or universe seed does not automatically grant permission to access or modify the referenced data.

The security and authorization systems must enforce the relevant access rules.

## 8. Error Handling and Logging

CORE must make failures understandable and diagnosable.

Validate data at boundaries, including browser requests, module interfaces, JSON reads, and persistent writes.

Use exceptions for exceptional failures and normal result structures for expected gameplay outcomes.

Catch exceptions at meaningful boundaries where the application can respond appropriately.

Logs should include relevant details such as:

- Timestamp and severity.
    
- Module and operation.
    
- Error code or exception type.
    
- Relevant non-sensitive entity IDs.
    
- A clear description of the failure.
    
- A request or correlation ID where available.
    

Logs must not expose passwords, credentials, or secret universe seeds.

A failed operation should not corrupt unrelated game state.

## 9. Procedural Generation and Persistence

Procedural generation creates deterministic baseline content from a universe seed and the applicable generation rules.

Persistence records changes made during gameplay.

Players sharing a universe must encounter the same persistent universe state, not merely identical generated starting content.

Generator versions and save compatibility must be handled explicitly so changes to the implementation do not silently invalidate existing universes.

## 10. RESTful API and External Integrations

CORE is intended to provide a RESTful API that exposes selected game information as JSON.

Potential uses include:

- Analyzing character progression.
    
- Tracking mining, crafting, business, or economic activity.
    
- Building external dashboards.
    
- Receiving feeds of game events or state changes.
    
- Developing third-party tools.
    
- Exporting authorized game data for analysis.
    

The API will be developed after the core game architecture is established.

It should use the same underlying application services and domain rules as the browser interface rather than bypassing the game modules.

API access must respect authentication, authorization, data ownership, and privacy requirements.

The API should not expose internal storage files or unrestricted account information.

Detailed API design will be maintained in a separate document.

## 11. Development Milestone: Universe Development Workbench

The initial milestone is a small working environment for testing the server backbone and procedural generation.

The workbench should support:

- Generating a bounded galaxy from a specified seed.
    
- Displaying a basic two-dimensional map.
    
- Inspecting generated star systems and properties.
    
- Verifying deterministic generation.
    
- Inspecting identifiers and generated data.
    
- Testing persistence separately from baseline generation.
    
- Testing error handling and diagnostic logging.
    

Account registration, full security functionality, and the external API can be developed as later milestones, provided the architecture anticipates them.

## 12. Open Architectural Decisions

- Exact PHP directory and namespace structure.
    
- Module packaging and data-access boundaries.
    
- Formal module interfaces and result conventions.
    
- Seed normalization and universe resolution.
    
- Account-to-character and character-to-universe relationships.
    
- Authentication and authorization implementation.
    
- Safe updates to shared universe state.
    
- Flat-file concurrency and recovery.
    
- API authentication, endpoints, and versioning.
    
- API access permissions and event-feed design.
    
- Save and generator versioning.
    

These decisions should be settled as implementation requirements become clearer.