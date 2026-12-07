# Design tokens

Design read: <YYYY-MM-DD>, <what was read: Pencil file and frames>

The inventory of the project's tokens: what `tokens.css` defines, where the value comes from in the design, and why it differs from the contract's neutral default. The
`esoul-design-system` skill fills it from the design; a person reviews it. The rules are in the guideline `package/design-system` (`frontend.md`, "Design tokens").

## Primitives

The palette and the scales `tokens.css` defines first. Semantic tokens read them; components never do.

| Token | Value (light / dark) | Design source | Change and reason |
| ----- | -------------------- | ------------- | ----------------- |

## Semantic tokens

One row per token of the contract (`design-system/contract.css` in the CSS root) that the project gives a value.

| Token | Value (light / dark) | Design source | Change and reason |
| ----- | -------------------- | ------------- | ----------------- |

## Component tokens

Only where the design needs one component to differ from the rest (`--button-padding-inline`); the component's CSS defines each with a semantic default.

| Token | Value (light / dark) | Design source | Change and reason |
| ----- | -------------------- | ------------- | ----------------- |

## Deviations

A visual deviation from the design, with the client's approval.

| Deviation | Reason | Client approval |
| --------- | ------ | --------------- |
