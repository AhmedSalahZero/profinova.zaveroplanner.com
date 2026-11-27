// ════════════════════════════════════════════════════════════════════
//  The colours a rich-text note keeps inside its own HTML.
//
//  The note editor of the Sales dashboard writes these into the note itself (a highlight, the cells of a
//  table the user inserted), and the note is saved as HTML. They are part of the saved note, not colours
//  of the page, so they do not follow the theme and must stay exactly as they are: a note saved before
//  and a note saved now look the same.
// ════════════════════════════════════════════════════════════════════

// the highlight colours of the toolbar, in its order
export const NOTE_HIGHLIGHTS = [
  { name: 'Yellow', colour: '#fef08a' },
  { name: 'Green', colour: '#bbf7d0' },
  { name: 'Red', colour: '#fecaca' },
  { name: 'Blue', colour: '#bfdbfe' },
]

// a head cell and a body cell of a table put in a note
export const NOTE_TABLE_HEAD = 'border:1px solid #4b5563;padding:8px 12px;background:#1e3a5f;color:#93c5fd;font-weight:400'
export const NOTE_TABLE_CELL = 'border:1px solid #374151;padding:8px 12px;background:#1f2937;color:#d1d5db'
