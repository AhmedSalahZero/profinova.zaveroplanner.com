// ════════════════════════════════════════════════════════════════════
//  The colours a Statistica series keeps as its own.
//
//  A user picks one of these (or any colour) for a series, and it is saved with the series
//  (StatisticaController, column "color", "#3b82f6" when none is given). It draws the series' line,
//  sparkline and tag on every Statistica page. It is data the user chose, not a colour of the page, so it
//  does not follow the theme and must stay exactly as it is: a series saved before and a series saved
//  now look the same.
// ════════════════════════════════════════════════════════════════════

// the swatches of the series form, in their order
export const SERIES_PALETTE = ['#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#06b6d4', '#f97316', '#ec4899', '#84cc16', '#14b8a6']

// the colour of a new series, the same as the server's default
export const DEFAULT_SERIES_COLOUR = '#3b82f6'
