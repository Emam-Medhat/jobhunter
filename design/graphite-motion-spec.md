# Graphite v2 motion spec

The video `graphite-motion-demo-8s-loop.mp4` was recorded frame by frame from `motion.html` (+ `motion.js`, `graphite.css`). Every number below is the value used in that file. Frame rate 30, 1440x1040, 8000 ms, loops.
Tokens: `graphite-tokens.json` / `graphite-tokens.css` (`--ease-*`, `--duration-*`, `--distance-*`, `--stagger-*`, `--scale-*`).

## Easing
- ease-out: `cubic-bezier(0.2, 0.8, 0.2, 1)` for entrances, hover, chip colour.
- ease-in-out: `cubic-bezier(0.65, 0, 0.35, 1)` for ring draw and filter collapse.
- spring: `cubic-bezier(0.34, 1.56, 0.64, 1)` for press release, ring number, ring pulse.

## Per element
| Element | Trigger | Property | From -> To | Duration | Delay | Easing |
|---|---|---|---|---|---|---|
| Job card `.jc` | list mount | opacity, transform | 0, translateY(12px) -> 1, none | 360 ms | 700 + 60 x index ms | ease-out |
| Filter chip `.chip` | list mount | opacity, transform | 0, translateY(8px) -> 1, none | 240 ms | 700 + 30 x index ms | ease-out |
| Match ring arc `.ring .fg` | list mount | stroke-dashoffset (pathLength 100) | 100 -> 100 - score | 700 ms | card delay + 120 ms | ease-in-out |
| Match number `.ring b` | list mount | opacity, scale | 0, 0.8 -> 1, 1 | 240 ms | card delay + 120 + 300 ms | spring |
| Skeleton overlay | page load | opacity | 1 -> 0 | 160 ms | 560 ms (fade 560-720) | linear |
| Skeleton shimmer `.sk` | while loading | background-position | 200% -> -200% | 1400 ms, infinite | 0 | linear |
| Card hover | pointer enter | `translate`, background, box-shadow | 0 -> -2px, card -> card-hover, none -> elevation.card-hover | 160 ms in and out | 0 | ease-out |
| Button / chip press | pointer down | scale | 1 -> 0.96 | 90 ms down, 160 ms up | 0 | spring on release |
| Chip select | click | background, text colour | surface.card/text.secondary -> accent-primary.default/#fff; previous chip reverses | 200 ms | press down (90 ms) | ease-out |
| Filtered-out card | filter applied | opacity, height, padding-y, margin-bottom, overflow | 1, full, 16px, 8px, visible -> 0, 0, 0, 0, hidden | 240 ms | 40 ms x k (k = order of removed cards) | ease-in-out |
| Apply button to Applied | click | background, text colour | accent-primary.default/#fff -> success.soft/success | 200 ms | after press down (90 ms) | ease-out |
| Apply label | click | opacity | 1 -> 0 | 120 ms | after press down | linear |
| Applied label | click | opacity, translateY | 0, 4px -> 1, 0 | 200 ms | press down + 60 ms | ease-out |
| Applied check icon | click | stroke-dashoffset (pathLength 1) | 1 -> 0 | 240 ms | press down + 120 ms | ease-out |
| Match ring pulse | after apply | scale | 1 -> 1.12 -> 1 | 360 ms | 300 ms after click | spring |
| Page loop seam (demo only) | end of demo | opacity of list + chips | 1 -> 0 | 320 ms | at 7520 ms | linear |

## Implementation notes
- Use the individual `translate` and `scale` properties for hover and press so they do not fight the entrance `transform`. Chrome, Safari 14.1+ and Firefox 72+ support them.
- Stagger in Blade: `style="--i: {{ $loop->index }}"` and `animation-delay: calc(700ms + var(--i) * 60ms)`; ring delay `calc(820ms + var(--i) * 60ms)`. Cap the stagger at the first 8 cards; later cards enter with no delay.
- Ring arc: `<circle pathLength="100" stroke-dasharray="100" stroke-dashoffset="calc(100 - var(--v))">`; animate with keyframes from `stroke-dashoffset: 100`. In RTL the arc starts at the top and runs counter-clockwise (the demo mirrors the SVG with `scaleY(-1)`).
- The 700 ms list base delay exists only to let the skeleton show. When data is already there (no skeleton), use base delay 0.
- Under `prefers-reduced-motion: reduce`: durations 1 ms, no translate or scale, ring shows final value at once.
- Not in the video: count-up of the numbers, page transitions, toast, sidebar collapse. Not specified, do not invent them.

## Mapping from the demo stylesheet to token names
The demo `graphite.css` uses short names. Token file names are the build's source of truth:
`--bg` = color-surface-page, `--surface` = color-surface-card, `--surface-2` = color-surface-card-hover, `--surface-3` = color-surface-raised, `--ink` = color-text-primary, `--ink-2` = color-text-secondary, `--muted` = color-text-muted, `--accent-lo` = color-accent-primary-default, `--accent` = color-accent-primary-hover, `--accent-hi` = color-accent-primary-text, `--accent-2` = color-accent-secondary-default.

## Addendum: themes and Arabic font
- Motion values are identical in light and dark. Only these colours change: card hover shadow becomes `0 8px 24px rgba(20,22,40,.12), 0 0 0 1px rgba(74,74,224,.30)` in light; chip and Apply colours come from tokens, so the keyframes in `motion.js` that hardcode dark hex values (hover background, chip select, Applied) must read tokens in the build.
- Arabic uses the same durations. Press and hover are unaffected by the font change.
