# CORE — API and Integration Architecture

**Status:** Proposed  
**Project:** CORE  
**Last updated:** 2026-10-23

## 1. Purpose

CORE is intended to provide a RESTful API that allows external applications to retrieve selected game data in JSON format.

The API will allow players and developers to analyze game activity, build external tools, and consume information from their CORE universe.

The API is a planned capability and does not need to be fully implemented during the initial server-backbone milestone.

However, the core architecture should avoid choices that would unnecessarily prevent its future development.

## 2. Goals

The API should eventually support:

- Retrieving authorized character information.
    
- Analyzing character progression and statistics.
    
- Inspecting selected universe and star-system information.
    
- Retrieving business, mining, crafting, and economic information.
    
- Accessing relevant activity history.
    
- Building external dashboards and analysis tools.
    
- Consuming feeds of relevant game activity.
    
- Integrating CORE with other applications.
    

The precise endpoints and available information will be defined as the underlying game systems mature.

## 3. JSON Responses

API responses will use JSON for structured data exchange.

Responses should have documented formats, predictable field names, and consistent representations of success and failure.

Data formats should not expose internal PHP objects or depend directly on the physical organization of stored JSON files.

API response structures should be treated as public contracts once external clients begin relying on them.

## 4. Architectural Boundaries

The API should use the same underlying application services and game rules as the browser interface.

A typical request should follow this path:

1. Receive the HTTP request.
    
2. Validate the request structure.
    
3. Authenticate the caller when required.
    
4. Check authorization and data visibility.
    
5. Invoke the appropriate application service.
    
6. Validate the result.
    
7. Serialize the response as JSON.
    
8. Return an appropriate HTTP status and response body.
    
9. Log relevant failures without exposing sensitive information.
    

The API should not bypass module boundaries or directly expose unrestricted access to internal storage.

## 5. Authentication and Authorization

The API must distinguish between identifying a caller and deciding what that caller is permitted to access.

A valid account or API credential does not automatically grant access to every character or universe.

Authorization rules should account for relevant ownership, universe membership, and the nature of the requested operation.

The authentication mechanism for external clients remains an open design decision.

The API must not expose passwords, private account information, or secret universe seeds through unrestricted endpoints.

## 6. Read Access and Future Write Access

The initial API goal emphasizes external analysis, information retrieval, and feeds.

Read-only access should be considered before introducing API operations that modify game state.

If write operations are added later, they must use the same validation, authorization, and domain rules as actions performed through the browser interface.

External clients must not be able to bypass resource requirements, business rules, or other gameplay restrictions.

## 7. API Versioning

API response formats and endpoints may evolve as CORE develops.

The design should provide a way to introduce incompatible changes without unexpectedly breaking external tools.

The exact versioning strategy remains undecided.

## 8. Activity Feeds

CORE may eventually provide feeds that allow external applications to track relevant game activity.

Potential uses include:

- Monitoring a character's progress.
    
- Tracking business operations.
    
- Analyzing resource extraction.
    
- Observing economic changes.
    
- Reviewing relevant events in a shared universe.
    

The implementation must define which events are available, who can see them, how long they are retained, and whether clients retrieve them by polling or another mechanism.

Real-time streaming is not a requirement for the initial implementation.

## 9. Data Privacy and Exposure

The API should expose only data intended for the requesting client.

Private account information must remain separate from shared universe data.

Even within a shared universe, some information may be private or restricted by gameplay rules.

API responses should be constructed from explicitly selected fields rather than returning complete internal records by default.

Secret universe seeds should not be included in public feeds or unrelated responses.

## 10. Logging and Error Responses

API errors should use consistent response formats and appropriate HTTP status codes.

Responses should provide enough information for a client to understand a failure without disclosing sensitive internal details.

Detailed diagnostic information belongs in server logs, not necessarily in responses returned to external clients.

Logs should include useful context such as the operation, relevant non-sensitive identifiers, and a request or correlation ID where available.

## 11. Development Strategy

The API will be developed after the core architecture and initial game systems are established.

The initial development priorities are:

1. Establish modular server architecture.
    
2. Implement deterministic universe generation.
    
3. Establish persistence and shared universe identity.
    
4. Define stable interfaces for game systems.
    
5. Implement the first usable gameplay systems.
    
6. Add authenticated API access to selected data.
    
7. Expand API coverage and activity feeds as needed.
    

The exact order may change as implementation experience reveals new requirements.

## 12. Open Questions

- Which endpoints will be introduced first?
    
- Which data will be publicly accessible?
    
- Which requests require authentication?
    
- What authentication method will external clients use?
    
- Will the API support write operations?
    
- How will API versions be managed?
    
- Which activities will be available through feeds?
    
- How will rate limits and abuse prevention work?
    
- How will external integrations be tested and documented?
    

These questions do not need to be resolved before the initial game backbone is built.