# P3 — break-reverts (API)

Run 2026-11-27 at `fa5b0b9` (Part A and Part B API committed). Each break is applied to one file, the
named test is run with `php -d memory_limit=1G vendor/bin/pest <file> --filter '<name>'`, the file is restored with
`git checkout -- <file>`, and the tree is checked clean at the end (`api tree clean`). The lines below are the
runner's own output lines (failures, the test names, the counts), verbatim; ANSI colours removed.

| # | Break | File | Caught by | Exit |
|---|---|---|---|---|
| BR1 | Approver gates use the majority | `app/Domain/Greenlight/Actions/Voting.php` | `DecideStageTest.php` › one yes passes | 1 |
| BR2 | Abstain counted as no | `app/Domain/Greenlight/Actions/Voting.php` | `DecideStageTest.php` › abstentions are left out | 1 |
| BR3 | A tie passes | `app/Domain/Greenlight/Actions/Voting.php` | `DecideStageTest.php` › a tie or all abstentions | 1 |
| BR4 | The state conditions removed from the guard and the decide (Transitions::where checks only the id) | `app/Domain/Greenlight/Actions/Transitions.php` | `ConcurrentGreenlightTest.php` › two people closing | 1 |
| BR5 | The vote reads the state in PHP instead of the locking guard update | `app/Domain/Greenlight/Actions/Voting.php` | `ConcurrentGreenlightTest.php` › two votes at once | 2 |
| BR6 | The server quadrant lock removed | `app/Domain/Greenlight/Actions/Voting.php` | `CastVoteTest.php` › Quadrant: the vote opens only | 1 |
| BR6b | The server quadrant lock removed (Sícala) | `app/Domain/Greenlight/Actions/Voting.php` | `GreenlightToolsTest.php` › refused until all four are scored | 1 |
| BR7 | The pool check removed | `app/Domain/Greenlight/Actions/Voting.php` | `CastVoteTest.php` › outside the stage pool | 1 |
| BR8 | A removed member's vote still counted | `app/Domain/Greenlight/Actions/Voting.php` | `CastVoteTest.php` › removed from the committee after voting | 1 |
| BR9 | Reopen without a new round | `app/Domain/Greenlight/Actions/Voting.php` | `ReopenReconsiderTest.php` › reopen: a greenlit committee vote | 1 |
| BR10 | close allowed to members | `app/Domain/Greenlight/Services/GreenlightAccess.php` | `CloseVoteTest.php` › a member may not close | 1 |
| BR11 | A partner sees the greenlight collection | `app/Domain/Slate/Services/ProjectAccess.php` | `GreenlightIsolationTest.php` › a partner company | 1 |
| BR12 | Intake required keys not checked | `app/Domain/Greenlight/Actions/RunPipeline.php` | `PipelineStepsTest.php` › submit: the six required | 1 |
| BR13 | Check-list count not checked | `app/Domain/Greenlight/Actions/RunPipeline.php` | `PipelineStepsTest.php` › send: all 22 items | 1 |
| BR14 | The vote tool authorize() lets any call through | `app/Domain/Greenlight/Sicala/Tools/CastGreenlightVoteTool.php` | `GreenlightToolsTest.php` › a card naming the stage | 1 |
| BR15 | The decision log trigger not created | `database/migrations/2026_11_27_100001_create_greenlight_tables.php` | `GreenlightSchemaTest.php` › append-only | 1 |
| BR16 | C2 for approvers removed | `app/Domain/Greenlight/Actions/RunPipeline.php` | `PipelineStepsTest.php` › C2: the last approver | 1 |
| BR17 | C2 for the committee removed | `app/Domain/Greenlight/Actions/ManageCommittee.php` | `CommitteeTest.php` › C2: the last member | 1 |
| BR18 | The quorum for an early close removed (P3) | `app/Domain/Greenlight/Actions/Voting.php` | `CloseVoteTest.php` › P3 quorum | 1 |
| BR20 | Walk D4: the "still counts" filter removed from the Quadrant vote's scored rule | `app/Domain/Greenlight/Actions/Voting.php` | `QuadrantScoresTest.php` › D4 | 1 |
| BR19 | C1: the logline added to the pipeline project fields | `app/Domain/Greenlight/Services/PipelineView.php` | `GreenlightIsolationTest.php` › allowlisted project fields only | 1 |

## BR1 — Approver gates use the majority

```
  ⨯ approver stages: one yes passes, however many no with dataset "init… 0.92s  
  ✓ approver stages: one yes passes, however many no with dataset "init… 0.06s  
  ⨯ approver stages: one yes passes, however many no with dataset "gutc… 0.08s  
   FAILED  Tests\Feature\Greenlight\DecideStageTest > approver stages: one y…   
  Failed asserting that two arrays are identical.
   FAILED  Tests\Feature\Greenlight\DecideStageTest > approver stages: one y…   
  Failed asserting that two arrays are identical.
  Tests:    2 failed, 1 passed (6 assertions)
```

## BR2 — Abstain counted as no

```
  ✓ quadrant and committee: yes must outnumber no; abstentions are left… 0.85s  
  ⨯ quadrant and committee: yes must outnumber no; abstentions are left… 0.11s  
  ⨯ quadrant and committee: yes must outnumber no; abstentions are left… 0.10s  
  ✓ quadrant and committee: yes must outnumber no; abstentions are left… 0.06s  
   FAILED  Tests\Feature\Greenlight\DecideStageTest > quadrant and committee…   
  Failed asserting that two arrays are identical.
   FAILED  Tests\Feature\Greenlight\DecideStageTest > quadrant and committee…   
  Failed asserting that two arrays are identical.
  Tests:    2 failed, 2 passed (8 assertions)
```

## BR3 — A tie passes

```
  ⨯ quadrant and committee: a tie or all abstentions is not approved wi… 0.91s  
  ⨯ quadrant and committee: a tie or all abstentions is not approved wi… 0.10s  
  ⨯ quadrant and committee: a tie or all abstentions is not approved wi… 0.08s  
  ✓ quadrant and committee: a tie or all abstentions is not approved wi… 0.09s  
  ⨯ quadrant and committee: a tie or all abstentions is not approved wi… 0.07s  
   FAILED  Tests\Feature\Greenlight\DecideStageTest > quadrant and committee…   
  Failed asserting that two arrays are identical.
   FAILED  Tests\Feature\Greenlight\DecideStageTest > quadrant and committee…   
  Failed asserting that two arrays are identical.
   FAILED  Tests\Feature\Greenlight\DecideStageTest > quadrant and committee…   
  Failed asserting that two arrays are identical.
   FAILED  Tests\Feature\Greenlight\DecideStageTest > quadrant and committee…   
```

## BR4 — The state conditions removed from the guard and the decide (Transitions::where checks only the id)

```
  ⨯ two people closing at once: the second finds it decided and writes…  1.74s  
   FAILED  Tests\Feature\Concurrency\ConcurrentGreenlightTest > two people c…   
  Failed asserting that two strings are identical.
  Tests:    1 failed (2 assertions)
```

## BR5 — The vote reads the state in PHP instead of the locking guard update

```
  ⨯ two votes at once: the last voter waits, sees the other vote, and…  11.57s  
   FAILED  Tests\Feature\Concurrency\ConcurrentGreenlightT…  RuntimeException   
  ➜  58▕     throw new RuntimeException('The worker never waited on the row lock.');
  Tests:    1 failed (0 assertions)
```

## BR6 — The server quadrant lock removed

```
  ⨯ Quadrant: the vote opens only with all four quadrants scored         0.95s  
   FAILED  Tests\Feature\Greenlight\CastVoteTest > Quadrant: the vote opens…    
  Expected response status code [409] but received 200.
Failed asserting that 200 is identical to 409.
  Tests:    1 failed (4 assertions)
```

## BR6b — The server quadrant lock removed (Sícala)

```
  ⨯ cast_greenlight_vote at Quadrant: refused until all four are scored… 0.84s  
   FAILED  Tests\Feature\Greenlight\GreenlightToolsTest > cast_greenlight_vo…   
  Failed asserting that an array has a key 'ok' with the value true.
Failed asserting that true matches expected false.
  Tests:    1 failed (2 assertions)
```

## BR7 — The pool check removed

```
  ⨯ someone outside the stage pool may not vote: 403, nothing stored     0.84s  
   FAILED  Tests\Feature\Greenlight\CastVoteTest > someone outside the stage…   
  Expected response status code [403] but received 200.
Failed asserting that 200 is identical to 403.
  Tests:    1 failed (1 assertions)
```

## BR8 — A removed member's vote still counted

```
  ⨯ someone removed from the committee after voting no longer counts (B… 0.89s  
   FAILED  Tests\Feature\Greenlight\CastVoteTest > someone removed from the…    
  Failed asserting that two arrays are identical.
  Tests:    1 failed (2 assertions)
```

## BR9 — Reopen without a new round

```
  ⨯ reopen: a greenlit committee vote opens in round 2; the old votes a… 0.90s  
   FAILED  Tests\Feature\Greenlight\ReopenReconsiderTest > reopen: a greenli…   
  Failed asserting that 1 is identical to 2.
  Tests:    1 failed (3 assertions)
```

## BR10 — close allowed to members

```
  ⨯ a member may not close a vote (BR10): 403                            0.87s  
   FAILED  Tests\Feature\Greenlight\CloseVoteTest > a member may not close a…   
  Expected response status code [403] but received 200.
Failed asserting that 200 is identical to 403.
  Tests:    1 failed (1 assertions)
```

## BR11 — A partner sees the greenlight collection

```
  ⨯ a partner company, even with edit, never reaches the owner pipeline… 1.19s  
   FAILED  Tests\Feature\Greenlight\GreenlightIsolationTest > a partner comp…   
  Failed asserting that an array contains 202.
  Tests:    1 failed (11 assertions)
```

## BR12 — Intake required keys not checked

```
  ⨯ submit: the six required answers and an approver at both stages (BR… 0.91s  
   FAILED  Tests\Feature\Greenlight\PipelineStepsTest > submit: the six requ…   
  Expected response status code [409] but received 200.
Failed asserting that 200 is identical to 409.
  Tests:    1 failed (1 assertions)
```

## BR13 — Check-list count not checked

```
  ⨯ send: all 22 items answered, flags allowed, and a committee (BR13)   0.85s  
   FAILED  Tests\Feature\Greenlight\PipelineStepsTest > send: all 22 items a…   
  Failed asserting that two strings are identical.
  Tests:    1 failed (2 assertions)
```

## BR14 — The vote tool authorize() lets any call through

```
  ⨯ cast_greenlight_vote: a card naming the stage, round and vote; only… 0.88s  
   FAILED  Tests\Feature\Greenlight\GreenlightToolsTest > cast_greenlight_vo…   
  Failed asserting that two strings are identical.
  Tests:    1 failed (2 assertions)
```

## BR15 — The decision log trigger not created

```
  ⨯ the decision log is append-only: no update, no delete; only an eras… 0.81s  
   FAILED  Tests\Feature\Greenlight\GreenlightSchemaTest > the decision log…    
  Failed asserting that two strings are identical.
  Tests:    1 failed (1 assertions)
```

## BR16 — C2 for approvers removed

```
  ⨯ C2: the last approver who counts cannot be removed once the pipelin… 0.90s  
   FAILED  Tests\Feature\Greenlight\PipelineStepsTest > C2: the last approve…   
  Expected response status code [409] but received 200.
Failed asserting that 200 is identical to 409.
  Tests:    1 failed (2 assertions)
```

## BR17 — C2 for the committee removed

```
  ⨯ C2: the last member who counts cannot be removed while a Quadrant o… 0.82s  
  ⨯ C2: the last member who counts cannot be removed while a Quadrant o… 0.04s  
   FAILED  Tests\Feature\Greenlight\CommitteeTest > C2: the last member who…    
  Expected response status code [409] but received 204.
Failed asserting that 204 is identical to 409.
   FAILED  Tests\Feature\Greenlight\CommitteeTest > C2: the last member who…    
  Expected response status code [409] but received 204.
Failed asserting that 204 is identical to 409.
  Tests:    2 failed (2 assertions)
```

## BR18 — The quorum for an early close removed (P3)

```
  ⨯ P3 quorum: at Quadrant and Committee a close needs votes from more…  0.86s  
  ⨯ P3 quorum: at Quadrant and Committee a close needs votes from more…  0.13s  
  ⨯ P3 quorum, every way but one: someone who left the pool does not co… 0.09s  
   FAILED  Tests\Feature\Greenlight\CloseVoteTest > P3 quorum: at Quadrant a…   
  Expected response status code [409] but received 200.
Failed asserting that 200 is identical to 409.
   FAILED  Tests\Feature\Greenlight\CloseVoteTest > P3 quorum: at Quadrant a…   
  Expected response status code [409] but received 200.
Failed asserting that 200 is identical to 409.
   FAILED  Tests\Feature\Greenlight\CloseVoteTest > P3 quorum, every way but…   
  Expected response status code [409] but received 200.
Failed asserting that 200 is identical to 409.
```

## BR19 — C1: the logline added to the pipeline project fields

```
  ⨯ C1: an approver not on the project sees the pipeline with the allow… 1.12s  
   FAILED  Tests\Feature\Greenlight\GreenlightIsolationTest > C1: an approve…   
  Failed asserting that two arrays are identical.
  Tests:    1 failed (8 assertions)
```

## BR20 — Walk D4: the "still counts" filter removed (run after the walk, on the uncommitted change; the file restored from a copy and compared byte for byte)

```
  ⨯ D4: a quadrant scored only by someone who no longer counts keeps th… 1.02s  
   FAILED  Tests\Feature\Greenlight\QuadrantScoresTest > D4: a quadrant scor…   
  Expected response status code [409] but received 200.
Failed asserting that 200 is identical to 409.
  Tests:    1 failed (7 assertions)
```

All twenty-one breaks were caught (a non-zero exit with the named test failing); `git status --short` in `api/` was empty afterwards. BR5's exit 2 is the concurrency test's own refusal (`The worker never waited on the row lock.`): without the guard update the vote takes no lock, which is exactly the fault.
