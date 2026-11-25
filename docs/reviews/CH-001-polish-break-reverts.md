# CH-001 — icon hover and final polish — break-reverts

Each change undone on its own, its test run, the change restored (tree clean after: `git status` empty at `5f5a024`). The diff and the failures are verbatim from each run's output; each diff names the file it breaks. Item 1 ran the unit file (`iconMotion.spec.ts`); items 7 and 10 ran `PRODMEE_E2E_WEB=dev npm run e2e -- slate-tabs.spec.ts -g Pedram`, full output in the `web/test-results/runs/<time>-dev/` folder each names.

## Item 1: the icon-only button's hover rule removed (`PmButton.vue`)

```diff
diff --git a/web/src/shared/design-system/PmButton.vue b/web/src/shared/design-system/PmButton.vue
index dc44ce1..f7729f7 100644
--- a/web/src/shared/design-system/PmButton.vue
+++ b/web/src/shared/design-system/PmButton.vue
@@ -167,9 +167,7 @@ const classes = computed(() => [
 .pm-button--icon-only .pm-icon {
   transition: transform var(--t-fast) ease;
 }
-.pm-button--icon-only:hover:not(:disabled) .pm-icon {
-  transform: var(--icon-hover);
-}
+
 .pm-button--icon-only:active:not(:disabled) .pm-icon {
   transform: var(--icon-press);
```

```
 }
     × an icon-only button's icon: 150ms on transform only; hover and press, never when disabled 1ms
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/shared/design-system/iconMotion.spec.ts > icon hover and press (DESIGN-SYSTEM.md §8) > an icon-only button's icon: 150ms on transform only; hover and press, never when disabled
AssertionError: a rule for .pm-button--icon-only:hover:not(:disabled) .pm-icon: expected -1 to be greater than -1
      Tests  1 failed | 3 passed (4)
```

## Item 7: Post back to the filled primary (`ProjectComments.vue`)

```diff
diff --git a/web/src/doors/slate/ProjectComments.vue b/web/src/doors/slate/ProjectComments.vue
index 583c10e..8fd35b5 100644
--- a/web/src/doors/slate/ProjectComments.vue
+++ b/web/src/doors/slate/ProjectComments.vue
@@ -132,7 +132,7 @@ const authorName = (c: CommentResource) =>
       </PmField>
       <PmButton
         type="submit"
-        variant="soft"
+        variant="primary"
         :loading="posting"
         :disabled="body.trim() === ''"
         data-test="comment-post"
```

```
  1) [desktop] › e2e/slate-tabs.spec.ts:290:1 › Pedram's look: the page fills the width, the tab row, the checklist accordion, one primary, the phone's bell (W1–W3, F1, F3) 

    Error: expect(locator).toHaveClass(expected) failed

    Locator: getByTestId('comment-post')
    Expected pattern: /pm-button--soft/
    Received string:  "pm-button pm-button--primary pm-button--md"
    Timeout: 10000ms

    Call log:
      - Expect "toHaveClass" getByTestId('comment-post') with timeout 10000ms
      - waiting for getByTestId('comment-post')
        24 × locator resolved to <button disabled type="submit" data-v-f20f4b1c="" data-v-52f91ed5="" data-test="comment-post" class="pm-button pm-button--primary pm-button--md">…</button>
           - unexpected value "pm-button pm-button--primary pm-button--md"


      311 |     // Final polish 7: on Overview the comment form's Post is Soft; Share is the page's only filled
      312 |     // primary.
    > 313 |     await expect(page.getByTestId('comment-post')).toHaveClass(/pm-button--soft/)
          |                                                    ^
      314 |     await expect(page.locator('#content .pm-button--primary:visible')).toHaveCount(0)
      315 |     await expect(page.locator('.pm-button--primary:visible')).toHaveCount(1)
      316 |
        at /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/e2e/slate-tabs.spec.ts:313:52

  1 failed
    [desktop] › e2e/slate-tabs.spec.ts:290:1 › Pedram's look: the page fills the width, the tab row, the checklist accordion, one primary, the phone's bell (W1–W3, F1, F3) 
  5 passed (25.4s)

e2e: exit 1; full output, results and failure traces in web/test-results/runs/2026-11-25T20-15-44-611Z-dev
```

## Item 10: the stage bar without the edge-fade class (`ProjectHeaderCard.vue`)

```diff
diff --git a/web/src/doors/slate/ProjectHeaderCard.vue b/web/src/doors/slate/ProjectHeaderCard.vue
index 99f73b4..c1bc6de 100644
--- a/web/src/doors/slate/ProjectHeaderCard.vue
+++ b/web/src/doors/slate/ProjectHeaderCard.vue
@@ -56,8 +56,7 @@ const fade = useEdgeFade(() => bar.value)
       v-if="stages.length"
       ref="bar"
       class="head__stages"
-      :class="fade.classes.value"
-      :data-cut="fade.cut.value"
+            :data-cut="fade.cut.value"
       :aria-label="t('slate.project.stageBar')"
       :tabindex="isPhone ? 0 : undefined"
       data-test="project-stage-bar"
```

```
  1) [phone] › e2e/slate-tabs.spec.ts:290:1 › Pedram's look: the page fills the width, the tab row, the checklist accordion, one primary, the phone's bell (W1–W3, F1, F3) 

    Error: phone: the stage bar hides its scrollbar

    expect(received).toBe(expected) // Object.is equality

    Expected: "none"
    Received: "auto"

      424 |       await stages.evaluate((el) => getComputedStyle(el).scrollbarWidth),
      425 |       'phone: the stage bar hides its scrollbar',
    > 426 |     ).toBe('none')
          |       ^
      427 |     expect(
      428 |       await stages.evaluate((el) => getComputedStyle(el).maskImage),
      429 |       'phone: the stage bar fades at its end',
        at /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/e2e/slate-tabs.spec.ts:426:7

    attachment #1: screenshot (image/png) ──────────────────────────────────────────────────────────
    test-results/runs/2026-11-25T20-16-10-426Z-dev/artifacts/slate-tabs-Pedram-s-look-t-42253-e-phone-s-bell-W1–W3-F1-F3--phone/test-failed-1.png
    ────────────────────────────────────────────────────────────────────────────────────────────────

    Error Context: test-results/runs/2026-11-25T20-16-10-426Z-dev/artifacts/slate-tabs-Pedram-s-look-t-42253-e-phone-s-bell-W1–W3-F1-F3--phone/error-context.md

    attachment #3: trace (application/zip) ─────────────────────────────────────────────────────────
    test-results/runs/2026-11-25T20-16-10-426Z-dev/artifacts/slate-tabs-Pedram-s-look-t-42253-e-phone-s-bell-W1–W3-F1-F3--phone/trace.zip
    Usage:

        npx playwright show-trace test-results/runs/2026-11-25T20-16-10-426Z-dev/artifacts/slate-tabs-Pedram-s-look-t-42253-e-phone-s-bell-W1–W3-F1-F3--phone/trace.zip

    ────────────────────────────────────────────────────────────────────────────────────────────────

  1 failed
    [phone] › e2e/slate-tabs.spec.ts:290:1 › Pedram's look: the page fills the width, the tab row, the checklist accordion, one primary, the phone's bell (W1–W3, F1, F3) 
  5 passed (16.9s)

e2e: exit 1; full output, results and failure traces in web/test-results/runs/2026-11-25T20-16-10-426Z-dev
```
