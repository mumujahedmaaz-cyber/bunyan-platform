# Codex-specific addendum to the Premium UI/UX Transformation Prompt

Use this addendum with the previously supplied UI/UX transformation prompt. The original prompt remains the overall mission; the following requirements sharpen execution in Codex.

1. Read the repository's `AGENTS.md` and `UI_UX_BRIEF.md` (if present). Build a grounded understanding of the actual product, its most important user jobs, and all existing routes/screens. Where the brief has placeholders, replace them with verified information or explicitly marked assumptions.
2. Inspect the current app in a browser before redesigning it if safe browser access is available. Capture baseline screenshots for representative screens, including at approximately 1440px desktop and 390px mobile widths.
3. Research relevant, real products and interaction patterns using browsing tools when available. Record source URLs and explain which patterns help users achieve the product's actual goals. Do not copy brand identities or whole layouts.
4. Choose a single cohesive design direction and define design tokens and component conventions. Prioritize understandable information architecture and task completion over appearance alone.
5. Work through the app in coherent, independently verifiable batches. Use a dedicated branch or checkpoints. Preserve working routes, API contracts, authorization, persistence, and business logic. Never replace real functionality with demos or mock data.
6. For each major screen/workflow, check primary actions, navigation, forms, validation, loading, empty, error, and success states. Exercise the actual rendered app with browser automation when available. Test desktop (around 1440px), tablet (around 768px), and mobile (around 390px); inspect screenshots and correct visible defects.
7. Run affected existing tests/builds and add meaningful regression checks for high-risk interactions. Check keyboard navigation, focus visibility, contrast, labels, and responsive overflow. If a tool/test is unavailable, state that explicitly.
8. Continue past a first implementation to actual visual QA and functional verification. Do not stop at a design proposal, component scaffold, or screenshot. Pause only for material business ambiguities, irreversible operations, or unsafe production access.
9. Deliver: a route/screen coverage inventory, a brief research/design rationale, implemented changes, relevant before/after screenshots, verified test results, and clearly stated remaining gaps. Distinguish tested facts from assumptions.

Do not automatically install a large UI framework, styling toolkit, or collection of agent skills. First evaluate the project's existing dependencies; introduce new tools only when they solve a specific problem.
