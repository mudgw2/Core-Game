The milestones for progressing from the backbone to a playable game.

# CORE — Development Roadmap

**Project:** CORE  
**Document Type:** Development Roadmap  
**Roadmap Version:** 1.0  
**Last Updated:** 2026-10-24  
**Current Accepted Release:** 0.1.49  
**Current Phase:** Foundation Development  
**Status:** In Progress

---

## 1. Project Vision

CORE is a modular, web-based science-fiction sandbox game inspired by EVE Online, Astrox Imperium, Starfinder 1e, and Traveller.

The long-term goal is to build an extensible game universe supporting characters, exploration, procedural generation, ships, resources, crafting, businesses, stations, and other gameplay systems.

The immediate goal is not to build a complete game or expand its user interface. The immediate goal is to establish a dependable backend capable of supporting those features without requiring repeated architectural rewrites.

CORE should grow through incremental development, with each release strengthening the foundation or demonstrating that the foundation works.

### Core Technology

- PHP for server-side logic and validation.
    
- JSON for structured configuration, catalogs, and persistent data.
    
- Flat-file storage for the initial persistence layer.
    
- HTML, CSS, and JavaScript for the development dashboard.
    
- A modular server architecture for future gameplay systems.
    
- Seed-driven procedural generation for reproducible universes.
    

### Long-Term Direction

The architecture should eventually support:

- Account registration and character management.
    
- Multiple characters and universes.
    
- Procedurally generated, reproducible universes.
    
- Persistent universe state shared by authorized participants.
    
- Exploration, navigation, scanning, and discovery.
    
- Ships, equipment, items, resources, and crafting.
    
- Businesses, stations, missions, and other gameplay systems.
    
- Additional modules without requiring unrelated systems to be rewritten.
    
- Future graphical development, including low-poly 3D rendering.
    
- Future API clients and other interfaces using the same backend services.
    

These are long-term capabilities, not a commitment to implement everything immediately.

---

## 2. Development Philosophy

### 2.1 Backend First

Backend architecture and data reliability take priority over user-interface expansion.

The existing dashboard is a development workbench used to operate, inspect, configure, and test CORE. It is not the primary development objective.

New dashboard features should only be introduced when they are necessary to support backend development, testing, administration, or diagnosis.

### 2.2 Data Integrity Is Foundational

Persistent data must remain valid and recoverable as the application grows.

CORE should use explicit schemas, server-side validation, stable identifiers, controlled writes, backups, revision checking, and deliberate schema evolution.

Invalid data must not silently become valid through arbitrary defaults or implicit assumptions.

### 2.3 Modular Architecture

Gameplay systems should communicate through documented interfaces and contracts.

A module should not need to understand another module's private file layout or internal implementation.

Shared infrastructure should provide common capabilities such as storage, logging, configuration, and service access.

### 2.4 Incremental Integration

Existing functionality must not be rewritten simply to accommodate new architectural ideas.

New infrastructure should first be demonstrated independently, then integrated into existing systems one subsystem at a time.

Every integration must preserve established behavior unless an intentional change is explicitly documented.

### 2.5 Tests Are Acceptance Gates

A release is not accepted merely because its code has been written or packaged.

Automated tests must be executed, results reported accurately, and failures resolved before the release is considered ready for acceptance.

Browser QA is the primary acceptance gate. CLI tests and PHP syntax checks provide additional coverage.

### 2.6 Preserve User Data

Upgrades must preserve existing live data.

The following directories must not be blindly overwritten during an upgrade:

- `storage/data/`
    
- `storage/logs/`
    
- `storage/backups/`
    

Configuration and content changes must also respect existing revision, validation, and backup protections.

---

## 3. Current Project Status

### Accepted Baseline: 0.1.49

The current accepted release is **CORE-PHP-Foundation 0.1.49**.

|Verification|Accepted Result|
|---|---|
|Browser QA|129 passed, 0 failed|
|CLI QA|44 passed, 0 failed|
|PHP syntax checks|Passed|
|ZIP integrity|Verified|

Release 0.1.49 introduced the initial module registration and initialization framework.

The framework provides module registration, dependency handling, initialization ordering, shared service access, and a demonstration of module-based service registration.

**Important:** The introduction of the framework does not mean that all existing CORE services have been migrated into it. That integration remains future work.

### Existing Capabilities

The existing codebase contains substantial implementations in the following areas:

- PHP application bootstrap and HTTP routing.
    
- JSON-backed persistence and controlled writes.
    
- Seed-driven universe identity and generation.
    
- Universe lifecycle operations.
    
- Character persistence and lifecycle operations.
    
- Navigation and travel.
    
- Scanning and discovery.
    
- Items, characteristics, crafting, and equipment fitting.
    
- Structured content management and validation.
    
- Development dashboard and automated QA.
    

These capabilities must be assessed against their complete acceptance criteria. Their presence in the source code does not, by itself, establish that every architectural requirement has been satisfied.

### Known Areas Requiring Further Work

- Integrate the module framework with existing backend services.
    
- Complete the requirements audit against the foundation specification.
    
- Verify storage and schema evolution requirements.
    
- Verify deterministic generation and generation-version behavior.
    
- Establish account registration, authentication, and ownership controls.
    
- Complete and verify the mining demonstration against its acceptance criteria.
    
- Review shared-universe persistence and authorization requirements.
    
- Conduct a foundation-wide review before expanding the scope.
    

---

# 4. Foundation Milestones

The original foundation plan contains nine milestones. Their order remains the guiding sequence, with detailed implementation work determined by the requirements audit and test results.

## Milestone 1 — Application Bootstrap

**Objective:** Establish a predictable application startup process and basic server infrastructure.

### Scope

- Application entry point and initialization.
    
- Configuration loading.
    
- HTTP request and response handling.
    
- Routing.
    
- Error handling and logging.
    
- Consistent application-level behavior.
    

### Acceptance Criteria

- The application starts reliably.
    
- Routes resolve predictably.
    
- Errors are handled in a controlled manner.
    
- Logging is available for diagnosing failures.
    
- Bootstrap behavior is consistent across application entry points.
    
- Existing application functionality remains operational.
    

**Status:** Substantial implementation exists. Full milestone acceptance should be confirmed against the original specification.

---

## Milestone 2 — Modular Framework

**Objective:** Establish a consistent framework for registering, initializing, and connecting CORE modules.

### Scope

- Module interface and identity.
    
- Module registration.
    
- Dependency declaration and validation.
    
- Initialization ordering.
    
- Shared service access.
    
- Module-to-module contracts.
    
- Predictable handling of initialization failures.
    
- Documentation of module responsibilities and interfaces.
    

### Acceptance Criteria

- Modules can be registered consistently.
    
- Duplicate module identifiers are rejected.
    
- Missing dependencies are detected.
    
- Circular dependencies are detected.
    
- Dependencies initialize in a valid order.
    
- Shared services are accessed through documented interfaces.
    
- Initialization failures are reported clearly.
    
- Existing gameplay and API behavior remain intact.
    
- New modules can be introduced without requiring unrelated application rewrites.
    

### Implementation Plan

1. Establish and test the module framework.
    
2. Audit how existing services are constructed and connected.
    
3. Identify a suitable, self-contained subsystem for integration.
    
4. Migrate that subsystem incrementally.
    
5. Add regression tests.
    
6. Repeat for additional subsystems when justified.
    

**Status:** Framework introduced in 0.1.49. Integration with existing backend services remains in progress.

**Next implementation priority:** Continue Milestone 2 by integrating the framework with an existing subsystem, after checking its dependencies and regression risks.

---

## Milestone 3 — Data and Persistence

**Objective:** Establish reliable data storage, validation, relationships, and recovery.

This milestone is foundational to the rest of the project. New gameplay systems should not introduce incompatible persistence patterns.

### Scope

- JSON-backed persistence.
    
- Stable entity identifiers.
    
- Explicit schemas and validation.
    
- Atomic writes.
    
- Revision checking.
    
- Backup and recovery.
    
- Relationship validation.
    
- Controlled error handling.
    
- Schema evolution and migration strategy.
    
- Separation of private account data from shared universe data.
    
- Protection against unauthorized or invalid modifications.
    

### Required Data Domains

The architecture must account for:

- Accounts.
    
- Characters.
    
- Universes.
    
- Star systems and other generated entities.
    
- Ships and equipment.
    
- Items and resources.
    
- Businesses and stations.
    
- Missions and activities.
    

Not all domains must be implemented immediately. The storage conventions and relationship model should accommodate their eventual introduction.

### Acceptance Criteria

- Persistent entities have stable identifiers.
    
- Identifiers are not derived from mutable display names.
    
- JSON syntax and required fields are validated.
    
- Relationships are validated when data changes.
    
- Invalid mutations are rejected.
    
- Writes do not leave partially written files.
    
- Revision conflicts are handled safely.
    
- Backups can be created and restored through controlled operations.
    
- Schema changes have a documented compatibility or migration strategy.
    
- Storage failures do not silently corrupt existing data.
    
- Live user data survives application upgrades.
    

**Status:** Significant infrastructure exists. A complete requirements-based audit remains necessary.

---

## Milestone 4 — Universe Identity and Seed Services

**Objective:** Establish a reliable identity model for generated universes.

A seed determines generated content; it is not a substitute for an entity identifier or an authorization credential.

### Scope

- Universe identity.
    
- Seed normalization.
    
- Seed-based lookup and resolution.
    
- Stable internal universe identifiers.
    
- Generation configuration and versioning.
    
- Separation of universe identity from generated entities.
    
- Relationships between characters and universes.
    

### Architectural Requirements

- The same accepted seed and generation configuration must resolve consistently.
    
- Generation version and configuration must be considered when reproducibility depends on them.
    
- A universe must have an internal identity independent of its seed.
    
- Sharing a seed must not grant access to private data or bypass permissions.
    
- The design must not assume that every account owns exactly one universe.
    
- The design must not assume that a universe can only ever have one participant.
    

### Acceptance Criteria

- Universe identity is resolved consistently.
    
- Seed handling is documented and validated.
    
- Internal IDs remain stable when display information changes.
    
- Generation inputs are sufficiently defined to reproduce the intended baseline.
    
- Universe membership and access rules are explicit.
    
- Private and shared data remain separated.
    

**Status:** Substantial functionality exists. Reproducibility, versioning, and the full identity model require verification against the architecture specification.

---

## Milestone 5 — Procedural Generation

**Objective:** Produce reproducible universe content from defined generation inputs.

### Scope

- Seed-driven generation.
    
- Deterministic generation rules.
    
- Star systems and generated universe structures.
    
- Stable identifiers for generated entities.
    
- Generation configuration.
    
- Separation of generated baseline data from persistent changes.
    

### Required Architectural Distinction

**Generated baseline:** The content produced by the seed, generation version, and configuration.

**Persistent universe state:** Changes made through gameplay or administration that must survive subsequent requests and restarts.

The design must establish how these two layers are combined without allowing routine regeneration to erase persistent state.

### Acceptance Criteria

- Identical supported generation inputs produce equivalent baseline output.
    
- Generation changes are versioned or otherwise managed deliberately.
    
- Generated entities have stable, unambiguous identities.
    
- Persistent changes survive restarts.
    
- Regeneration does not silently erase persistent state.
    
- The architecture supports future expansion of generated content.
    

**Status:** Universe generation exists. Full reproducibility and persistent-state interaction still require verification.

---

## Milestone 6 — Development Workbench

**Objective:** Provide the minimum operational interface needed to develop, test, and maintain CORE.

### Scope

- Application status and development controls.
    
- Visibility into backend behavior.
    
- Content inspection and editing.
    
- Structured JSON editing.
    
- Validation before writes.
    
- QA execution.
    
- Diagnostic information.
    

### Design Principle

The workbench must support backend development without becoming a reason to delay it.

Structured controls should be preferred over unrestricted text entry whenever the application already has a defined schema or catalog.

For example, item categories should come from the category catalog rather than arbitrary user-entered strings.

### Acceptance Criteria

- Developers can inspect relevant application state.
    
- Structured content is validated before being saved.
    
- Invalid changes are rejected with useful feedback.
    
- Successful changes use controlled, revision-aware writes.
    
- Existing data is protected by backup and recovery mechanisms.
    
- Automated QA can be run from the workbench.
    
- The dashboard remains consistent with the backend API contracts.
    

**Status:** A functioning workbench and structured content-management capabilities exist. Continue improving it only when needed to support backend development or administration.

---

## Milestone 7 — Character Module

**Objective:** Establish the character domain and its relationship to accounts and universes.

### Scope

- Character identity.
    
- Character persistence.
    
- Character lifecycle.
    
- Character-to-account ownership.
    
- Character-to-universe relationships.
    
- Attributes, skills, progression, and inventory.
    
- Equipment and fittings.
    
- Character location and travel.
    
- Scanning and discovery state.
    
- Future gameplay progression.
    

### Architectural Requirements

- Character IDs are stable and independent of character names.
    
- Ownership is validated server-side.
    
- Character mutations validate all affected relationships.
    
- Character state persists across requests and restarts.
    
- Private character state is not exposed through public or shared interfaces.
    
- Characters cannot modify entities outside their permitted scope.
    

### Acceptance Criteria

- Character state is stored and retrieved reliably.
    
- Ownership is explicit and enforceable.
    
- Character-to-universe relationships are validated.
    
- Mutations preserve data integrity.
    
- Existing character APIs behave consistently.
    
- Account and authorization integration does not require rewriting character gameplay services.
    

**Status:** Substantial character functionality exists. Account ownership and authentication integration remain important gaps to resolve.

---

## Milestone 8 — Mining Demonstration

**Objective:** Demonstrate that the foundation supports an end-to-end gameplay activity using the established architecture.

Mining is a demonstration of the underlying systems, not merely a standalone feature.

### Intended Coverage

The demonstration should exercise the relevant parts of the backend, including:

- Character identity and state.
    
- Universe and location context.
    
- Resource definitions.
    
- Resource discovery or availability.
    
- Gameplay validation.
    
- Resource collection.
    
- Inventory changes.
    
- Persistent state.
    
- Error handling.
    
- Module and service contracts.
    

### Acceptance Criteria

- The activity can be executed through documented server-side operations.
    
- Invalid actions are rejected.
    
- Resource and inventory changes are validated.
    
- Persistent changes survive restarts.
    
- Relevant relationships and ownership rules are enforced.
    
- The activity can be extended without embedding its rules into unrelated systems.
    
- Automated tests cover success and failure cases.
    

**Status:** Related capabilities, including discovery, items, and crafting, exist. The complete mining milestone must be checked against its original acceptance criteria before it is declared complete.

---

## Milestone 9 — Foundation Review

**Objective:** Verify that the foundation is sufficiently stable and extensible before significantly expanding gameplay.

### Review Areas

- Application bootstrap.
    
- Module registration and initialization.
    
- Service contracts and dependencies.
    
- Persistence and data integrity.
    
- Stable identifiers and relationships.
    
- Universe identity.
    
- Deterministic generation.
    
- Separation of generated and persistent data.
    
- Character lifecycle and ownership.
    
- Mining demonstration.
    
- API validation and authorization.
    
- Backup and recovery.
    
- Automated regression coverage.
    
- Upgrade safety and documentation.
    

### Acceptance Criteria

- Each milestone has an explicit acceptance result.
    
- Known gaps are documented.
    
- Critical data-integrity and security requirements are satisfied.
    
- Existing functionality passes regression tests.
    
- New modules can be added through documented interfaces.
    
- The system can demonstrate a complete gameplay flow.
    
- Upgrade and recovery procedures are documented.
    
- Remaining limitations and architectural decisions are recorded.
    

**Status:** Pending a complete requirements-based review.

---

# 5. Data Architecture Requirements

The following rules apply across milestones.

## Stable Identifiers

Every persistent entity should have a stable identifier appropriate to its domain.

Identifiers must not change merely because a display name changes.

Seeds and identifiers serve different purposes.

## Explicit Relationships

Relationships must be stored and validated explicitly, including:

- Account → Character.
    
- Character → Universe.
    
- Character → Ship or equipment.
    
- Business → Owned entities.
    
- Activity → Affected entities.
    

Clients must not be trusted to supply valid ownership or authorization relationships.

## Validation

Server-side validation must cover:

- JSON syntax.
    
- Required fields.
    
- Data types.
    
- Identifier validity.
    
- Relationship validity.
    
- Ownership and permission rules.
    
- Universe-context rules.
    
- Domain-specific constraints.
    
- Revision conflicts.
    
- Schema compatibility.
    

Errors should be controlled, informative, and logged appropriately without leaking private information.

## Generated and Persistent Data

Generated universe content and persistent universe changes must remain conceptually separate.

The storage design must make it possible to reproduce a universe's generated baseline without losing accumulated state.

## Shared Universes

Participants sharing a universe must resolve to the same authoritative persistent universe state.

Seed sharing must not bypass access controls.

The implementation must distinguish between:

- Identifying a universe.
    
- Being a member of a universe.
    
- Viewing data.
    
- Modifying data.
    
- Owning private account or character information.
    

## API Contracts

APIs must expose defined operations and validated data rather than unrestricted access to storage files.

Browser and API operations must enforce the same underlying ownership, validation, and authorization rules.

## Schema Evolution

Changes to stored JSON structures must be deliberate.

Before changing a persistent schema, determine:

1. Whether existing files remain compatible.
    
2. Whether migration is required.
    
3. Whether old data can be restored.
    
4. Whether readers and writers agree on the schema version.
    
5. Whether the change affects existing APIs or modules.
    

---

# 6. Release and Testing Workflow

Every implementation iteration follows the same process.

### Step 1 — Define Scope

Identify the requirement being addressed, its dependencies, and the acceptance criteria.

### Step 2 — Inspect the Current Baseline

Review the existing implementation and tests before modifying code.

### Step 3 — Implement Incrementally

Make the smallest coherent change that satisfies the intended requirement.

Avoid unrelated refactoring and unnecessary UI changes.

### Step 4 — Execute Tests

Run the applicable checks:

- CLI QA.
    
- Browser QA.
    
- PHP syntax checks.
    
- Additional targeted tests for the changed subsystem.
    
- Regression tests for affected existing behavior.
    
- ZIP integrity checks for the release package.
    

Report actual results. Never claim a test passed unless it was executed successfully.

### Step 5 — Package the Release

Provide:

- A versioned ZIP archive.
    
- Release notes.
    
- A description of changes.
    
- Test results.
    
- Upgrade and data-preservation instructions.
    
- Known limitations.
    

### Step 6 — User Acceptance

The user installs the package and runs the browser QA suite.

The release is accepted when the user reports a passing result or the reported failures have been resolved and retested.

### Step 7 — Update the Roadmap

Update the accepted baseline, milestone status, and next implementation priority.

**A proposed or packaged release is not automatically an accepted release.**

---

# 7. Release History

|Release|Status|Summary|
|---|---|---|
|0.1.48|Accepted|Browser QA isolation fix; 123 browser tests passed.|
|0.1.49|Accepted|Introduced module registration and initialization framework; 129 browser tests passed.|
|0.1.50|Planned|Integrate the module framework with an existing backend subsystem, following dependency and regression analysis.|

The CLI QA suite for 0.1.49 reported 44 passed and 0 failed. PHP syntax checks and ZIP integrity checks also passed.

Release 0.1.50 has not yet been accepted or implemented.

---

# 8. Immediate Development Plan

## Next Iteration — 0.1.50

**Primary objective:** Demonstrate that the module framework works with existing CORE functionality.

### Planned Work

1. Audit how the application currently constructs services and connects their dependencies.
    
2. Identify a small, self-contained subsystem suitable for module integration.
    
3. Define the module's initialization responsibilities and service contracts.
    
4. Integrate the subsystem without changing its external behavior unnecessarily.
    
5. Preserve existing API responses and persistent data formats.
    
6. Add tests for module initialization, dependencies, service registration, and existing behavior.
    
7. Run the full regression suite.
    
8. Package the release only after the implementation and test results have been verified.
    

### Explicitly Out of Scope

Unless the audit identifies a direct dependency, this iteration should not expand into:

- A redesigned dashboard.
    
- New graphical rendering.
    
- Broad gameplay expansion.
    
- A wholesale rewrite of existing services.
    
- An unplanned migration of all backend systems.
    

### Completion Criteria

The module framework must be demonstrated with real CORE functionality, and existing behavior must continue to pass regression tests.

The next subsystem should be selected based on the actual dependency structure, not convenience alone.

---

# 9. Subsequent Priorities

These priorities are provisional. Their order may be adjusted when the requirements audit reveals dependencies or correctness problems.

## Priority A — Finish Modular Integration

- Integrate existing services incrementally.
    
- Clarify module responsibilities.
    
- Standardize shared service contracts.
    
- Remove unnecessary direct dependencies between modules.
    

## Priority B — Complete Persistence and Data Architecture

- Verify validation and storage guarantees.
    
- Document persistent schemas and relationships.
    
- Establish schema evolution procedures.
    
- Verify backup and restoration behavior.
    
- Confirm that upgrade procedures preserve user data.
    

## Priority C — Verify Universe Identity and Generation

- Confirm seed normalization.
    
- Verify reproducibility.
    
- Document generation versioning.
    
- Verify the separation between generated baselines and persistent state.
    
- Confirm that universe identity and authorization remain distinct.
    

## Priority D — Establish Account and Ownership Architecture

- Define account identity and storage.
    
- Establish secure authentication.
    
- Define character ownership.
    
- Enforce server-side authorization.
    
- Separate private account data from shared universe state.
    

Account and ownership design should precede any assumption that multiple users can safely share persistent universe data.

## Priority E — Complete the Character and Mining Milestones

- Verify character lifecycle requirements.
    
- Integrate ownership and universe context.
    
- Demonstrate an end-to-end gameplay activity.
    
- Verify persistence and failure handling.
    
- Extend automated coverage.
    

## Priority F — Foundation Review

Review the complete foundation against its documented acceptance criteria.

Only after the critical requirements are satisfied should major expansion of gameplay or user-facing features take precedence.

---

# 10. Open Architectural Decisions

These decisions must be explicitly resolved and documented when their implementation becomes necessary.

- What identifier format should each entity domain use?
    
- How should universe seeds be normalized?
    
- How are generation versions represented and maintained?
    
- Which generated entities are stored, regenerated, or cached?
    
- How is persistent universe state reconciled with generated baselines?
    
- Can an account own multiple characters?
    
- Can a character access multiple universes?
    
- How is universe membership represented?
    
- What permissions govern shared universe operations?
    
- How are concurrent modifications handled?
    
- Which schema changes require migrations?
    
- Which operations are exposed through the API?
    
- What authentication and authorization model will be used?
    
- What is the boundary between modules, shared services, and persistence?
    

Decisions should be recorded in the relevant architecture document rather than existing only in conversation history.

---

# 11. Definition of Foundation Complete

The foundation should not be considered complete merely because the application starts or the test suite passes.

The foundation is complete when:

- The application has predictable startup and error handling.
    
- Modules can be registered, initialized, and connected through documented contracts.
    
- Persistent data is validated, recoverable, and protected from accidental corruption.
    
- Entity identifiers and relationships are stable.
    
- Universe identity and generation are reproducible under documented conditions.
    
- Generated baselines and persistent state are handled correctly.
    
- Character ownership and authorization are enforced.
    
- The mining demonstration proves the architecture supports an end-to-end gameplay activity.
    
- Automated tests cover both successful operations and important failure cases.
    
- Existing functionality survives upgrades and architectural integration.
    
- The requirements audit has no unresolved critical gaps.
    
- The system can be extended without unnecessary rewrites of unrelated components.
    

---

# 12. Current Decision

**Accepted baseline:** 0.1.49

**Current phase:** Foundation Development

**Immediate focus:** Integrate the module framework with existing backend functionality.

**Development constraint:** Backend architecture and data stability take priority over UI expansion.

**Next release:** 0.1.50, planned but not yet implemented.

**Acceptance rule:** Every release must be tested and accepted before the next iteration begins.

The roadmap is a living document. Update its status and priorities as requirements are verified, implementation results become available, and architectural decisions are resolved.