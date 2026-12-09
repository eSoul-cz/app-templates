/**
 * Decorators for the Astro stories of components that sit in a column of a grid on the site (a card, a form card): the story is shown as one cell of an `app-grid`
 * with these `data-columns` (`'1 2 3'`: one column, two from the medium breakpoint, three from the large one), not as wide as the canvas.
 */
export const inColumns = (columns: string) => (story: () => string) => `<div class="app-grid" data-columns="${columns}"><div>${story()}</div></div>`;
