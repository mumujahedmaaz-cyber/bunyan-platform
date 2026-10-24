# Brand & UI/UX Specification — Arabic-first Dark Platform

## Status and precedence
**Approved user direction.** This document supersedes earlier suggestions of violet, neon-blue, light mode, or generic SaaS visuals. Preserve unrelated engineering, safety, and product rules from AGENTS.md and other files. If old UI guidance conflicts, reconcile it before implementation.

## Design concept
**Contemporary Arabic · Dark Edition** — expressive, authentic, premium Arabic-first digital product. Visually distinctive and atmospheric while maintaining extremely clear, fast, direct everyday UX. The product must feel designed, not themed. Do not copy competitor layouts or branding.

## Non-negotiables
1. **Dark mode exclusively**. Never ship light-theme surfaces, a light-mode toggle, or flashes of light backgrounds.
2. **Brand identity preserved**: warm sand, dark brown, burnt orange, stone gray. Refine shades for contrast, but never replace this identity with a different palette.
3. **Arabic is primary**: RTL page, navigation, hierarchy, interactions, and content are first-class. Mixed Arabic/English, LTR codes, URLs, phone numbers, and dates must render predictably.
4. **Alexandria** is the primary Arabic UI font. Use legitimate sources or local licensed assets. Choose font weights deliberately; avoid arbitrary tracking on joined Arabic script. Provide robust fallback.
5. **Expressive Arabic identity** without clichéd pseudo-calligraphy, indiscriminate Islamic decoration, stock mosque silhouettes, or cultural stereotyping. Inspired by contemporary Arabic typography, balanced geometry, architectural rhythm, and warm materials — adapted to the application's purpose.
6. **Professionally consistent SVG iconography** (Lucide, Tabler, or an appropriate coherent set), never emoji/pictographic emoji for navigation, controls, stats or states. Do not wrap every icon in a pastel rounded square.
7. **Full redesign, not a reskin**: reconsider information architecture, page structure, navigation, empty states, user journeys, forms, tables, responsiveness, visual hierarchy and interaction feedback. Preserve working business logic and features.
8. **Accessible and responsive**: target WCAG 2.2 AA where applicable; keyboard focus, meaningful semantics, high contrast, reduced motion; test actual RTL screens in browser.

## Brand colors: starting design tokens (refine with contrast testing)
- `--bg: #100D0C` — deep warm charcoal / main canvas
- `--surface-1: #171210` — primary chrome / sidebar
- `--surface-2: #211A17` — cards / sections
- `--surface-3: #2B211D` — elevated interactive surfaces
- `--border: #3A2B25` — subtle borders
- `--sand: #F4EAD5` — primary warm text / quiet highlight
- `--brown: #5D4037` — foundational brand brown / tonal treatment
- `--orange: #D35400` — burnt orange accent, sparingly used
- `--orange-hover: #E66B1A` — optional derived hover; verify contrast
- `--stone: #9E9E9E` — secondary UI neutral
- `--secondary-text: #B8A89B` — warm secondary text

**Contrast caution:** `#F4EAD5` text on `#D35400` is ~3.49:1 and does not meet WCAG AA normal-text contrast. `#100D0C` text on `#D35400` is ~4.64:1 and is a better combination for normal-size button labels. Test all color pairs, including hover/disabled, using tools; do not assume palette roles guarantee accessibility. Avoid orange for large areas.

## Typography and Arabic layout
- Alexandria for display headings, body, labels and navigation; select weights by hierarchy and measure legibility at small sizes.
- Set `lang="ar" dir="rtl"` where appropriate and honor nested language changes.
- Use logical CSS properties (`padding-inline`, `margin-inline`, `inset-inline`, `border-inline`, etc.) to avoid hardcoded LTR assumptions.
- Use `dir="ltr"` / `bdi` for URLs, codes, technical values, account identifiers and mixed-direction strings as appropriate.
- Numbers and dates: choose one locale convention suited to the product; use proper numeric formatting and test decimal separators, units and RTL ordering.
- Spacious Arabic line-height and readable paragraph measures; no gratuitous letter-spacing on Arabic glyphs.
- Directional arrows/chevrons should reflect navigation direction where appropriate; do not blindly mirror non-directional icons.

## Background and identity treatments
- Distinctive layered **warm dark atmosphere**, not flat #000 everywhere: delicate radial ember lighting, subtle sand/brown depth, fine noise or intentional texture, selective masked geometric motifs inspired by modern Arabic visual rhythm.
- Concentrate expression in dashboard/welcome/section headers, celebratory moments, and high-level surfaces. Ordinary tables, forms and reading areas remain calm and highly readable.
- Background motifs must have low contrast, never obstruct text or controls, and avoid GPU-heavy effects or continuous expensive canvases.
- Make the personality through typography, composition, spacing, custom high-quality visual detail, and purposeful motion — not indiscriminate glow, gradients, ornamental badges or piles of cards.

## Motion language
- Intentional, tactile, elegant and moderately expressive at focal moments.
- Small interactions typically ~120–200ms; spatial/navigation transitions ~200–350ms. Prefer predictable easing, simple transforms/opacity, no blocking delays.
- Use purposeful active-nav transitions, menu reveal, refined hover/focus/pressed feedback, page change continuity, and selective hero ambient movement.
- Respect `prefers-reduced-motion` including for ambient backgrounds; avoid endless shimmer, large parallax and animated decoration throughout workflows.
- Do not install an animation library if native CSS or an existing library does the job cleanly.

## UX expectations
- Intuitive first-use experience with obvious primary action and clear status feedback.
- RTL sidebar with meaningful groups, genuine icons, proper active indicator, accessible collapsed behavior and tooltips if icon-only.
- Refactor dashboards for hierarchy, significance and useful information, not decorative metrics.
- Forms need clear Arabic labels, help/error text, proper validation and confirmation.
- Tables need practical density, sorting/filtering and responsive handling suited to real tasks.
- Always design loading, empty, success, error, disabled, selected and destructive states.
- Content should use real terminology from the application; never invent business functionality or replace real data with placeholders.

## Validation and deliverables
- Capture baseline and redesigned screenshots of representative pages at desktop and mobile; visually compare and iterate.
- Test actual browser interactions, form paths, RTL layout, long Arabic labels, mixed-language text and viewport changes.
- Run relevant build/typecheck/lint/test commands; do not claim tests passed unless run.
- Provide before/after summary, files changed, design tokens, UX improvements, verification evidence, known issues and safe follow-up work.
- Separate work in a branch/worktree where possible; avoid unrelated backend/database modifications. Request approval for risky or irreversible changes.
