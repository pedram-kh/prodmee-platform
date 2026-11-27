# P3 — Greenlight — walk

One walk, at the end of the run (Pedram, 2026-11-24). Only the steps that need a person's eyes. Pedram
sets up his own people and projects; Claude Code writes nothing to the dev database.

Before you start: you need at least three people in one company (say an owner and two members), and a
project with one member on it. Seat the committee on the Team page (W5 first if you like).

| # | Step | What to look at | Result |
|---|---|---|---|
| W1 | Desktop, English. On a project, open the **Greenlight** tab (last tab). Start greenlight; open the intake form, fill the six starred answers (try the prefilled genre and logline), tick a few documents; name an approver for Initial review and one for Gut-check; "Intake complete, to Initial review". Vote as each approver (sign in as them). Score the four quadrants, attach a PDF to one; the committee votes. Open the check-list, answer the 22 (flag one), Send. The committee votes → **Greenlit** | The flow as a whole; layout of the stepper, vote blocks, dialogs; wording; the status pill on the tab | |
| W2 | Phone width, Spanish: the same tab, the intake and check-list dialogs (full screen), a vote block | Layout, nothing scrolls sideways; the Spanish terms (cadena de titularidad, garante de finalización, Evaluación intuitiva…) | |
| W3 | Sícala, on the real service: "Where is *the project* in greenlight?" (get_greenlight); as a committee member "Vote yes on *the project*" → the card → confirm; as an owner "Close the vote"; at Ready "It needs development: …" | Real answers; the cards' wording (project, stage, round, vote); nothing happens without Confirm | |
| W4 | Mailpit (http://localhost:8030): a "vote needed" and a "decided" email | Wording (no project title, by ruling P11) | |
| W5 | The **Greenlight** page in the navigation with two or more pipelines ("Waiting for your vote" first); the Team page's committee chip and Add / Remove; as a committee member who is not on the project, open the pipeline from the notification or the list | Layout; the pipeline-only page shows only title, format and genre | |

Left out, each covered by a test: every voting rule (`DecideStageTest`), close early and the quorum
(`CloseVoteTest`), reopen and reconsider (`ReopenReconsiderTest`), the guards (`CastVoteTest`,
`PipelineStepsTest`), who sees what (`GreenlightIsolationTest`, `GreenlightListTest`), races
(`ConcurrentGreenlightTest`), the committee and C2 (`CommitteeTest`), notifications' recipients
(`PipelineFlowTest`, `PipelineStepsTest`), Sícala's rules (`GreenlightToolsTest`), the e2e flow in both
language orders (`greenlight.spec.ts`).
