# Gayuhnet Central Ticketing Design Direction

Dial: ENERGY 1 / RHYTHM 2 / MOTION 2

## Brand Identity
- Product: Central Ticketing & ISP Field Operations (Gayuhnet)
- Audience: Admin, Operator NOC, and Field Technicians managing multi-tenant outage tickets, customers, and ODP infrastructure.
- Tone: Calm, direct, operational Indonesian copy. Clear facts, zero marketing buzzwords, zero em dashes.

## Color System (WCAG AA Verified)
Two core colors (neutral navy-slate + Gayuhnet Navy) and one deliberate accent (Gayuhnet Orange).

### Light Mode
- Canvas: `#F6F7FA`
- Surface: `#FFFFFF`
- Surface Alt: `#F1F3F8`
- Primary Ink: `#12182B` (17.63:1 on surface)
- Secondary Ink: `#4A5568` (7.53:1 on surface)
- Structural Hairline: `#D9DFEB`
- Interactive Control Border: `#64748B` (4.76:1 on surface)
- Gayuhnet Navy Primary: `#1E2B7A` (12.49:1 with `#FFFFFF`), Hover `#16205E`
- Gayuhnet Navy Tint: `#EAEEF9` with `#1E2B7A` (10.76:1)
- Gayuhnet Orange Accent (key focus/active marker only): `#B84E07` (5.08:1 with `#FFFFFF`), Tint `#FFF3E8` with `#9A3F06` (6.23:1)

### Dark Mode
- Canvas: `#0B1020`
- Surface: `#12192E`
- Surface Alt: `#1B243E`
- Primary Ink: `#F1F5F9` (15.92:1 on surface)
- Secondary Ink: `#B8C4DC` (9.94:1 on surface)
- Structural Hairline: `#24304F`
- Interactive Control Border: `#7B8BB0` (5.12:1 on surface, 4.50:1 on alt surface)
- Gayuhnet Navy Primary: `#2B40A8` (8.74:1 with `#FFFFFF`), Hover `#344CC4`
- Gayuhnet Navy Tint: `#1B2852` with `#C7D6FF` (9.84:1)
- Gayuhnet Orange Accent: `#F59B42` (8.01:1 on surface, 8.10:1 with `#12182B` ink)

### Semantic Statuses
- Pending: Light `#075985` on `#E0F2FE` (6.59:1), Dark `#BAE6FD` on `#0C2D48` (10.66:1)
- Process: Light `#92400E` on `#FEF3C7` (6.37:1), Dark `#FDE68A` on `#3B2506` (11.60:1)
- Close: Light `#166534` on `#DCFCE7` (6.49:1), Dark `#BBF7D0` on `#0B2E1B` (12.20:1)
- Danger/Error: Light `#9F1239` on `#FFE4E6` (6.68:1), Dark `#FECDD3` on `#3F0A1A` (11.73:1)

## Typography, Radius, Elevation, and Motion
- Font: `Plus Jakarta Sans`, system sans fallback. Numerals use `tabular-nums` in counters, tables, and dates.
- Page title scale: fluid `clamp(1.25rem, 1.05rem + 0.8vw, 1.625rem)`.
- Labels: sentence case (`text-xs font-semibold`), no wide-tracked shouting all-caps headings.
- Radii: `12px` (`rounded-xl`) on panels/modals, `8px` (`rounded-lg`) on buttons/inputs/nav rows, `6px` (`rounded-md`) on status chips.
- Elevation: flat surfaces separated by hairline borders. Reserve shadows for menus, dialogs, and subtle hover feedback on linked statistics.
- Glassmorphism: modal backdrop only (1 element max).
- Motion clarifies state changes. Use 120–150 ms for controls, 180–220 ms for panels and navigation, 350 ms for port capacity, and 400 ms for the initial chart draw. Keep displacement small and preserve keyboard focus.
- Show busy indicators only during work. Skip decorative motion, including chart animation, when `prefers-reduced-motion: reduce` is active.
- Identity motif: 3px Gayuhnet Orange left active marker on active navigation item and clean navy primary actions.
