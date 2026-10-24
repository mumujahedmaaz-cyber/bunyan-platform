# UI/UX Product Brief

## Vision
Transform the existing functional application into a polished, premium-feeling product whose workflows are immediately clear, efficient, consistent, and approachable for its actual users. High-quality usability takes priority over decorative aesthetics.

## Product discovery — fill from repository and confirmed project context
- Product purpose: Arabic technical learning platform for discovering workshops and bootcamps, applying to cohorts, and verifying certificates; staff manage admissions, cohort operations, reviews, and community inquiries.
- Primary users and their experience level: prospective technical learners, workshop participants, certificate verifiers, community partners, and authorized operations staff. Familiarity varies; assume public users need plain Arabic guidance.
- Three most important user jobs: find an appropriate cohort and understand registration status; submit and verify an application; administer cohort admissions and learning outcomes. Certificate verification is a separate public task.
- Highest-traffic screens: no analytics evidence supplied. Prioritize homepage/catalog, cohort detail/application, and staff operations as a workflow-based assumption.
- Supported languages / RTL requirements: Arabic RTL with English technical names, emails, URLs, cohort codes, and tokens isolated LTR.
- Target devices and browsers: responsive public and admin interfaces. Actual QA uses the built-in Chromium browser at 1440×1000, 820×1180, and 390×844; other browser engines remain unverified.

## Experience goals
- Each page communicates location, purpose, primary next action, and system status.
- Common tasks use the fewest *reasonable* steps without hiding essential information.
- Forms, search, filtering, tables, and confirmation/error states are obvious and efficient.
- Information hierarchy is strong; the interface remains readable when data is dense.
- Accessibility and responsiveness are built into components.

## Visual direction
Choose and justify an original design direction after studying the application's category and relevant products. Prefer refined typography, deliberate spacing, restrained color, consistent iconography, and subtle feedback. Avoid unnecessary gradients, nested cards, huge empty spaces, animation for its own sake, and generic SaaS-template styling.

## Non-negotiables
- Preserve working backend behavior, real data, permissions, APIs, and user flows.
- No fabricated interactions, removed functionality, or unapproved production changes.
- Maintain a reusable, well-documented component/design-token system.
- Visually inspect and interact with the running app in a safe environment before declaring completion.

## Acceptance checklist
- Primary workflows can be completed end to end.
- Relevant desktop, tablet, and mobile screens have been inspected.
- Forms and controls show appropriate loading, success, error, empty, and disabled states.
- Keyboard focus/interaction and relevant accessibility checks pass.
- Existing build/tests for affected modules pass, or failures are documented with evidence.
- Before/after screenshots, design rationale, and unresolved concerns are included in the handoff.

## Research log (Codex fills in)
Record links to comparable products, patterns adopted or rejected, and why those choices fit the real application's users. Do not present invented research as actual browsing.

## Research findings — 2026-10-21
- https://www.coursera.org/professional-certificates — reviewed the public catalog source and its goal/category/search organization. Adopted searchable discovery and clear program summaries; did not copy branding.
- https://maven.com/ — reviewed public course, workshop, and category navigation. Adopted explicit program type and registration-state actions. Marketplace pricing and checkout patterns do not fit this community application.
- https://linear.app/features — reviewed public product organization for planning, building, insights, and mobile. Used restrained workspace hierarchy as a reference. No authenticated Linear workflow was tested.
These were web research observations, not user interviews or measured usability studies.

## Implemented design system
Superseded by BRAND_UI_UX_SPEC.md: Contemporary Arabic · Dark Edition. Canvas #100d0c; warm surfaces #171210, #211a17, #2b211d; sand #f4ead5; burnt-orange action #d35400 with deep-ink foreground; secondary text #b8a89b; focus #f4c28f. Alexandria is the primary Arabic and Latin family. Shared tokens and responsive components live in resources/css/ui.css through the existing Vite entry; reusable authored SVG icons live in resources/views/components/icon.blade.php. The rebuilt catalog, application composition, grouped admin navigation, form editor and operational workspace prioritize tasks. Reduced motion and keyboard focus are supported. See UI_UX_VALIDATION_REPORT.md for actual verification and limitations.

## Known product/content questions
Published program records named 65115ذذ and 292+2+ appear to be test content. They were preserved; a content owner should review publication. Traffic priority is assumed, and successful email/Telegram delivery requires an integration environment. The administration form editor now supports visual editing with advanced JSON access and regression coverage for metadata preservation.
