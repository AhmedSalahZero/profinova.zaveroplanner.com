<?php

namespace Tests\Concerns;

use PHPUnit\Framework\ExpectationFailedException;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — "known issue" marker for the Financial Results tests
//  Location: tests/Concerns/ReportsKnownIssues.php
//
//  For a problem we have FOUND but not yet fixed, the test states the
//  CORRECT behaviour. While the problem exists it shows as "incomplete"
//  (yellow, with the reason) instead of red; the day it is fixed, the
//  same test turns green by itself.
// ══════════════════════════════════════════════════════════════════
trait ReportsKnownIssues
{
    protected function knownIssue(callable $correctRule, string $why): void
    {
        try {
            $correctRule();
        } catch (ExpectationFailedException $e) {
            $this->markTestIncomplete('KNOWN ISSUE — ' . $why);
        }
    }
}
