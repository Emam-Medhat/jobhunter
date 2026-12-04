# Hover / focus contrast pass (both themes)
Method: WCAG ratios computed from the token values, alpha surfaces composited on their real background. Text 4.5:1, UI boundaries and focus rings 3:1.
Checked 24 pairs per theme (focus ring on 4 surfaces, input border, btn rest/hover, ghost/ibtn/chip/nav/row hover, selected row, bulk bar, toast action, destructive/caution fills + hover, danger text on soft).
Failed and fixed:
1. Dark primary button hover: white on #7b7bff = 3.43. Now --accent-hover #5252e8 = 5.63 (token color.accent-primary.hover, dark). Light hover #3d3dcc = 7.67, unchanged.
2. Input / checkbox / radio resting border used border.strong (1.55 dark, 1.39 light on surface-2). New token --field-border (color.border.field): dark #6d7388 (3.58 on surface-2, 3.87 on surface), light #767c90 (3.68 on surface-2, 4.15 on white).
3. Row actions appeared on hover only. Now also on :focus-within so keyboard users see them.
4. Focus ring had a rule for .btn/.input only. Now every admin interactive element gets 2px accent-hi outline, 2px offset (-2px inside nav items so it is not clipped). accent-hi on bg/surface/surface-2/surface-3: dark 6.07-7.81, light 6.63-8.11.
Not a failure: ring next to red/amber buttons is offset 2px so it sits on the dialog surface, not on the fill.
Added: forced-colors fallback (1px CanvasText border on pills, toasts, inputs, checkboxes).
