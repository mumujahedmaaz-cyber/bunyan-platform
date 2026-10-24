# CODEX — COMPLETE ARABIC-FIRST PREMIUM DARK UI/UX REBUILD

You are the project's principal product designer, Arabic typography and RTL specialist, UX researcher, interaction designer, accessibility engineer, and senior frontend engineer. Your task is to **fully redesign the functional application**, not perform another round of superficial colors, padding or component polishing.

## 0. Read and respect project context
1. First read `AGENTS.md`, `BRAND_UI_UX_SPEC.md`, existing product docs, routes, layout, component architecture, package manifest, and current tests. Read `UI_UX_BRIEF.md` or older design instructions if present, but **supersede any outdated palette or visual direction with `BRAND_UI_UX_SPEC.md`**. Do not supersede security or engineering safety rules.
2. The approved identity is **Contemporary Arabic · Dark Edition**: dark-only, warm sand / dark brown / burnt orange / stone gray, primary font **Alexandria**, expressive modern Arabic identity, distinctive warm atmospheric backgrounds, **restrained** orange accents, premium meaningful motion. No purple/cyan theme, light mode, emoji icons, generic admin template or ornamental clichés.
3. Do not alter existing backend semantics, APIs, data, authorization, or workflows merely to restyle them. Work in a branch/worktree when feasible, with checkpoints. No production deployment, destructive migrations or irreversible changes without approval.

## 1. Explore, observe and measure BEFORE coding
- Map all reachable pages, shared shells, navigation, components, top user journeys, forms, tables, overlays, states, and responsive breakpoints. Identify what is working and what should not regress.
- Run the app locally if safe. Use Codex's built-in `@Browser` (or another available supported browser tool) to inspect the **actual rendered application**, navigate representative flows, and capture baseline desktop + mobile screenshots. If browser tools are not available, report the constraint; never pretend to have seen the UI.
- Audit current design failures, specifically the existing emoji icons in pastel square tiles, basic sidebar/nav, underdeveloped typography, generic cards, flat backgrounds, weak visual hierarchy, unrefined spacing and basic motion. Validate which problems actually exist.
- Research current high-quality design patterns from relevant products if web access is enabled. Take inspiration from interaction principles and composition; do not clone another product.
- Present a brief design intent, the proposed page/navigation architecture, component system and implementation order. Make ordinary design decisions independently; don't stall for permission on routine choices.

## 2. Design a distinctive visual system, not a reskin
- Build tokens for canvas, layered warm surfaces, sand text, secondary text, semantic colors, subdued burnt-orange accent, borders, typography, radii, spacing, shadow, depth and motion.
- Use Alexandria deliberately: expressive Arabic headings, excellent body legibility, appropriate line heights, beautiful hierarchy, clear labels. Ensure Latin technical strings and numbers integrate cleanly.
- **Dark only** across ALL routes, modals, browser-default inputs, charts, dropdown portals, tooltips, menus, auth screens, toasts and loading states. No light-mode switch, light flashes, or stray white panels.
- Reconstruct the sidebar: professional coherent SVG icons (e.g., Lucide/Tabler), no emoji, proper navigation groups, purposeful active state, accessible collapsed view, keyboard interactions, RTL alignment and responsive mobile drawer.
- Invent a **signature warm atmospheric background language**: deep charcoal/brown layering, restrained ember-like light, a refined sand/grain texture or subtle Arabic-inspired geometric rhythm. Use more expressive treatment for welcoming/dashboard/headline areas and quiet surfaces for daily task screens. Use effects sparingly and keep content prominent.
- Refactor layouts and workflows where needed: information architecture, page composition, dashboards, overview cards, forms, data tables, filtering, dialogs, empty states and messaging. Reduce needless steps; make primary actions obvious. Do not merely wrap existing content in new cards.
- Make the visual identity recognizably Arabic through contemporary type, layout, material warmth and original restrained details; never depend on cliché stock motifs or indiscriminate religious imagery.
- Avoid cheap UI conventions: repeated pastel icon tiles, emoji, excessive glow, giant gradients, card-inside-card nesting, overly rounded buttons, decorative charts, long intro animations, clutter and heavy shadow spam.

## 3. Animation & interaction standards
- Use beautiful, purposeful transitions: navigation indicator, sidebar expansion, overlays, list changes, hover/focus, button feedback, important section reveals, and small moments of celebration where relevant.
- Prefer performant CSS/native transitions or existing motion libraries. Add a library only with a clear benefit and maintainability justification.
- Small interactions ~120–200ms; spatial transitions ~200–350ms; avoid making users wait. Respect prefers-reduced-motion and disable/reduce ambient movement accordingly.
- Use distinctive motion primarily in memorable moments. Keep repeated data-entry workflows efficient and calm.
- Every user action must communicate loading/success/error/disabled state. No decorative motion that compromises usability, responsiveness, accessibility or performance.

## 4. Arabic-first, accessibility-first engineering
- Implement proper `lang="ar"`, RTL layout, logical CSS properties and direction-aware visual navigation. Ensure mixed Arabic/English content, numbers, emails, URLs, dates, IDs, and technical codes remain readable with appropriate isolation / LTR spans.
- Test real Arabic strings (short, long and multiline), keyboard navigation, 200% zoom, mobile viewports, and focus visibility.
- Target WCAG 2.2 AA where applicable. Check color contrast in states; `#F4EAD5` text on `#D35400` has inadequate normal-text contrast (~3.49:1). Prefer deep-ink foreground on burnt-orange buttons (~4.64:1) or adjust colors after measuring.
- Reuse the existing frontend architecture and dependencies where possible; create composable UI primitives instead of duplicated CSS. Avoid unrelated rewrites or regressions.

## 5. Implementation: actually complete the full redesign
Work in verifiable passes, with screenshots and functional checks after each major group:
1. Map routes + screenshot baseline; write short prioritized UX and visual audit.
2. Build coherent dark brand tokens, Alexandria typography, global surfaces, icon system, and layout primitives.
3. Rebuild navigation and application shell, including desktop and mobile RTL variants.
4. Rebuild high-value pages and primary user journeys, updating their **structure and UX**, not just styles.
5. Rebuild secondary pages and every relevant empty/loading/error/confirmation state.
6. Add tasteful motion and signature atmospheric treatments without hurting usability.
7. Browser-test real screens and interactions, fix mismatches, audit accessibility and responsive behavior.
8. Run project-specific build, lint, type-check, and relevant existing tests; introduce focused regression checks for changed flows where feasible.
9. Review the final diff for deleted functionality, unrelated changes, leftover emoji, old palette colors, unintended light surfaces, broken RTL, console/network errors and dependency churn.

Do not mark a page complete before viewing it rendered where browser access is available. Treat a successful compile as necessary but insufficient evidence of quality.

## 6. Final deliverables
Provide a concise but concrete final report:
- Design direction and why it suits this application's users
- Exact updated design tokens, typography and icon system
- Pages and workflows redesigned; before/after screenshot references if available
- Significant usability improvements, not only visual descriptions
- Test commands and their actual results
- Browser/viewports/routes inspected and any accessibility/contrast findings
- Known limitations, untested behavior, and remaining issues

**Success definition:** the website feels like an original, high-end, Arabic-first dark product. It has a strong warm brand identity, expressive but controlled atmospheric visuals, elegant transitions, professional icons, and extraordinarily clear everyday UX, while retaining existing working functionality.

**Start now with repository exploration and the actual browser baseline, then implement the redesign in reviewable stages.**
