What CORE is and what we're trying to build.

**Project Name:** CORE  
**Document Type:** Project Overview  
**Status:** Initial Concept  
**Version:** 0.1

---

## 1. Project Concept

CORE is a web-based science-fiction sandbox game combining elements of space simulation, procedural world generation, and tabletop role-playing games.

The game draws inspiration from:

- **EVE Online** — Space-based gameplay and the possibility of a shared universe.
    
- **Astrox Imperium** — Single-player space simulation and sandbox gameplay.
    
- **Starfinder 1st Edition** — Science-fiction role-playing mechanics.
    
- **Traveller** — Science-fiction role-playing, character-based gameplay, and exploration.
    

CORE is intended to provide a flexible, procedurally generated game universe in which players can create characters, select a universe setting, and begin playing within a generated environment.

The initial focus is not on building every game mechanic. Instead, development will begin by establishing a flexible, modular server architecture that can support the game's future systems.

## 2. Core Development Objective

The first development objective is to determine whether the CORE server backbone can be designed as a modular and extensible system.

The architecture must allow individual systems to be developed, expanded, and maintained independently.

These systems may represent different categories of functionality, including:

- Game mechanics.
    
- Game data.
    
- Procedural generation.
    
- Other supporting systems introduced as development progresses.
    

The initial implementation should prioritize the server architecture and its ability to support modular expansion.

Individual gameplay systems can be developed incrementally once the underlying architecture has been established.

## 3. Technology Foundation

CORE will use a web-based architecture.

### Initial technology stack

|Technology|Intended Role|
|---|---|
|PHP|Server-side code and game logic|
|JSON|Structured data representation and exchange|
|Flat-file database|Persistent storage of game data|
|HTML|Web interface structure|
|CSS|Interface styling|
|JavaScript|Client-side behavior and interactive gameplay|

The precise responsibilities and boundaries of these technologies will be defined during technical architecture development.

The initial storage approach is a flat-file database, with JSON used for structured data. The specific storage format, organization, access methods, and persistence rules remain to be designed.

## 4. Single-Player Gameplay

CORE is initially designed to be played by an individual player through a web interface.

The intended starting process is:

1. The player chooses a character.
    
2. The player chooses a universe setting.
    
3. The game generates or accesses the appropriate universe.
    
4. The character enters the game at a starting location.
    
5. The player begins exploring and interacting with the environment.
    

The exact character creation process, available universe settings, starting conditions, and gameplay mechanics remain to be specified.

## 5. Procedural Universe Generation

Procedural generation is a fundamental part of CORE.

Game environments and their associated data will be generated using a seed value, fractal algorithms, or a combination of procedural techniques.

The intention is to generate vast amounts of game data and provide substantial replayability without requiring every environment and object to be manually authored.

The seed is a key component of universe generation.

The eventual generation architecture must support the creation of a universe that can be identified and reproduced through its generation parameters.

The specific algorithms, generation hierarchy, data models, and reproducibility requirements will be defined in separate technical specifications.

## 6. Shared Seed Universes

Although CORE begins as a single-player game, its procedural universe model is intended to support interaction between different players.

Each player can create a character and enter a universe generated from a selected seed.

Players who share the same universe seed can access the same seed universe, allowing their characters to interact within a common environment.

These interactions do not necessarily need to occur in real time.

This concept establishes a potential path from individual single-player experiences toward a shared, persistent-feeling environment in which multiple players occupy the same generated universe.

The technical implementation of shared universe state, player synchronization, persistence, and interactions between characters remains a future design task.

**Important distinction:** Sharing a seed establishes the intended relationship between generated universes. It does not, by itself, resolve how player actions and changes to the universe will be shared or persisted.

## 7. Future Graphics and Movement

CORE is intended to receive low-polygon 3D graphics in a later development phase.

A JavaScript-based rendering and interaction system will be needed to support the eventual graphical interface.

The future graphics system should accommodate assets and representations such as:

- GLB models for 3D objects.
    
- SVG images for suitable graphical elements.
    

Player movement and interaction should eventually support:

- Mouse input.
    
- WASD movement.
    
- Extended keyboard mappings.
    

The exact rendering engine, asset pipeline, movement model, camera behavior, and input configuration have not yet been selected.

These capabilities are future development objectives rather than requirements for the initial server-backbone milestone.

## 8. Architectural Direction

CORE will be developed around a modular architecture.

The intention is to create a foundation that allows game systems to be added and expanded without requiring the entire application to be redesigned.

The initial architectural investigation should establish:

- How the server backbone operates.
    
- How individual systems are separated.
    
- How systems communicate with one another.
    
- How game data is represented and accessed.
    
- How procedural generation fits into the architecture.
    
- How the web interface communicates with the server.
    
- How the architecture can accommodate future gameplay systems.
    

These are architectural questions to investigate, not finalized implementation decisions.

## 9. Initial Development Priority

The first priority is to establish and evaluate the modular server backbone.

The initial objective is to prove that CORE can support independently expandable systems and structured game data before investing heavily in individual mechanics or graphical features.

The initial milestone should focus on architectural viability rather than attempting to deliver the complete game.

Low-polygon graphics, advanced movement, and shared-universe interactions belong to later development stages unless subsequent planning establishes a specific reason to prioritize them earlier.

## 10. Open Questions

The following topics require further design work.

### Architecture

- What constitutes a CORE system or module?
    
- How will modules register, communicate, and exchange data?
    
- Which responsibilities belong on the server, and which belong in the browser?
    
- How will the architecture accommodate future expansion?
    

### Data and Persistence

- How will the flat-file database be organized?
    
- Which data should be stored as JSON?
    
- How will generated data differ from player-created or player-modified data?
    
- How will saved games and shared universe state be persisted?
    

### Procedural Generation

- How will universe seeds be selected and represented?
    
- What will the universe generation hierarchy look like?
    
- Where will fractal algorithms be useful?
    
- How will generation remain reproducible as the game evolves?
    

### Gameplay

- What character creation options will be available?
    
- What universe settings can players select?
    
- How will starting locations be determined?
    
- Which gameplay systems should be developed first?
    

### Shared Universes

- How will players access the same seed universe?
    
- How will character