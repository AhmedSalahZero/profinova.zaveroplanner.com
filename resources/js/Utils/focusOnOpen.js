// v-focus: puts the cursor in a field when its page opens. The HTML autofocus attribute works on a full page load
// only, not when Inertia swaps the page.
export const vFocus = { mounted: (el) => el.focus() }
