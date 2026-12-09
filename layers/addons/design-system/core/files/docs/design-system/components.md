# Component map

The map from the design's components to the code: the components the addon shipped, and the project's own. The `esoul-design-system` skill fills it from the design; a person reviews it. The rules are in
the guideline `package/design-system` (`frontend.md`, "Design to component map").

## Component map

Only components are listed: a component has behaviour, CSS of its own, or a structure that pages reuse for different content. The layout classes (`app-stack`, `app-cluster`, `app-grid`, `app-sidebar`, `app-center`) and the utilities of `utilities.css` are not components, and a structure used once stays in the page's HTML.

A component's code is one folder, `ui/<Name>/`: `<Name>.vue` and/or `<Name>.astro`, `<Name>.css` (the component's CSS, scoped by its class `.app-<kebab-name>`, in `@layer components`, as `AppButton.css`; no `<style>` block), `<Name>.astro.stories.ts` and/or `<Name>.vue.stories.ts`, and the a11y spec of a widget.

`Status` is one of `template` (the copy as the addon shipped it), `edited` (the copy changed; the reason is in the Deviations table) or `own` (the project's own component).

| Pencil component › variant | Component | Props / variant | Status |
| -------------------------- | --------- | --------------- | ------ |

## Deviations

What differs from the template, and a visual deviation from the design with the client's approval.

| Component | What differs from the template | Reason | Client approval |
| --------- | ------------------------------ | ------ | --------------- |
