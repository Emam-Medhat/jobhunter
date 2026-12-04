# Graphite v2 contrast check (WCAG 2.x, computed)

Body text and small text need 4.5:1. Large text (20px bold company-mark letters) and UI strokes (ring arc) need 3:1. Translucent soft fills are blended over the surface they sit on. Computed from the token values, not from screenshots.

## dark theme

| Pair | Ratio | Needed | Result |
|---|---|---|---|
| ink on page | 16.74 | 4.5 | pass |
| ink2 on page | 8.25 | 4.5 | pass |
| muted on page | 6.17 | 4.5 | pass |
| ink on card | 15.73 | 4.5 | pass |
| ink2 on card | 7.76 | 4.5 | pass |
| muted on card | 5.80 | 4.5 | pass |
| ink on hover | 14.52 | 4.5 | pass |
| ink2 on hover | 7.16 | 4.5 | pass |
| muted on hover | 5.36 | 4.5 | pass |
| ink on raised | 13.03 | 4.5 | pass |
| ink2 on raised | 6.42 | 4.5 | pass |
| ink on sidebar | 16.96 | 4.5 | pass |
| ink2 on sidebar | 8.36 | 4.5 | pass |
| muted on sidebar | 6.26 | 4.5 | pass |
| on-accent on button | 5.00 | 4.5 | pass |
| on-accent on selected chip | 5.00 | 4.5 | pass |
| accent-text on accent-soft (over card), nav active | 6.61 | 4.5 | pass |
| accent-text on accent-soft (over card), tag | 5.98 | 4.5 | pass |
| secondary on secondary-soft (tag, over card) | 7.72 | 4.5 | pass |
| success on success-soft (over card) | 7.51 | 4.5 | pass |
| warning on warning-soft (over card) | 7.81 | 4.5 | pass |
| danger on danger-soft (over card) | 5.56 | 4.5 | pass |
| success text on card | 9.78 | 4.5 | pass |
| warning text on card | 10.35 | 4.5 | pass |
| danger text on card | 6.80 | 4.5 | pass |
| ink2 on raised (tag) | 6.42 | 4.5 | pass |
| company mark: best of white or #0c0d11, worst hue (20px bold = large text) | 4.44 | 3.0 | pass |
| ring accent stroke vs card (UI 3:1) | 5.32 | 3.0 | pass |
| ring warn stroke vs card (UI 3:1) | 10.35 | 3.0 | pass |
| ring track vs card (decor, info only) | 1.21 | 1.0 | pass |

## light theme

| Pair | Ratio | Needed | Result |
|---|---|---|---|
| ink on page | 16.58 | 4.5 | pass |
| ink2 on page | 7.38 | 4.5 | pass |
| muted on page | 4.95 | 4.5 | pass |
| ink on card | 18.07 | 4.5 | pass |
| ink2 on card | 8.04 | 4.5 | pass |
| muted on card | 5.39 | 4.5 | pass |
| ink on hover | 16.03 | 4.5 | pass |
| ink2 on hover | 7.13 | 4.5 | pass |
| muted on hover | 4.78 | 4.5 | pass |
| ink on raised | 14.77 | 4.5 | pass |
| ink2 on raised | 6.57 | 4.5 | pass |
| ink on sidebar | 18.07 | 4.5 | pass |
| ink2 on sidebar | 8.04 | 4.5 | pass |
| muted on sidebar | 5.39 | 4.5 | pass |
| on-accent on button | 6.27 | 4.5 | pass |
| on-accent on selected chip | 6.27 | 4.5 | pass |
| accent-text on accent-soft (over card), nav active | 6.99 | 4.5 | pass |
| accent-text on accent-soft (over card), tag | 6.99 | 4.5 | pass |
| secondary on secondary-soft (tag, over card) | 5.30 | 4.5 | pass |
| success on success-soft (over card) | 5.29 | 4.5 | pass |
| warning on warning-soft (over card) | 5.13 | 4.5 | pass |
| danger on danger-soft (over card) | 5.03 | 4.5 | pass |
| success text on card | 6.12 | 4.5 | pass |
| warning text on card | 6.11 | 4.5 | pass |
| danger text on card | 5.91 | 4.5 | pass |
| ink2 on raised (tag) | 6.57 | 4.5 | pass |
| company mark: best of white or #0c0d11, worst hue (20px bold = large text) | 4.44 | 3.0 | pass |
| ring accent stroke vs card (UI 3:1) | 6.27 | 3.0 | pass |
| ring warn stroke vs card (UI 3:1) | 3.46 | 3.0 | pass |
| ring track vs card (decor, info only) | 1.22 | 1.0 | pass |

## Changes this check forced

 - Dark `color-text-muted` was #6d7384 (3.85:1 on card, fail). Now #8b91a3 (5.80:1 on card).
 - Light success text #0b7a55 -> #09704c, light secondary text #0a7488 -> #086b7e (both were just under 4.5 on their soft fills).
 - Company mark letter colour is now chosen per hue: white or #0c0d11, whichever contrasts more (white alone failed 1.8:1 on green and cyan marks).
 - `.nav .count` on the active item now uses accent-primary-default, not accent-primary-hover (white on #7b7bff was 3.6:1).
 - Light theme ring gradient is #4a4ae0 -> #0a8fa8 (the dark cyan end failed 3:1 on white).

Result: 60 of 60 pairs pass. Not checked: hover/pressed states, placeholder text colour inside inputs (app already has its own inputs), focus ring on every component, Arabic text rendering size.