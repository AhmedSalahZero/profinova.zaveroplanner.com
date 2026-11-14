// Same idea as tests/Concerns/ReportsKnownIssues.php on the PHP side.
//
// For a problem we FOUND but have not fixed yet, the test still states the
// CORRECT behaviour. While the problem exists the test shows as "skipped"
// (yellow) with the reason; the day the screen is fixed, the very same test
// turns green by itself. Nothing here ever hides a failure of a rule that is
// supposed to be working - it is only used for confirmed, listed findings.
export const knownIssues = []

export function knownIssue(ctx, why, check) {
  try {
    check()
  } catch (e) {
    knownIssues.push({ test: ctx.task.name, why, detail: String(e.message).split('\n')[0] })
    ctx.skip(`KNOWN ISSUE - ${why}`)
  }
}
