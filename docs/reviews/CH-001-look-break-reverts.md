# CH-001 — Pedram's look — break-reverts

Each change undone on its own, the look's tests run (`PRODMEE_E2E_WEB=dev npm run e2e -- slate-tabs.spec.ts -g "Pedram|audience"`), the change restored. The revert's diff and the run's failures are verbatim from the run's output; the full output of each run is in the `web/test-results/runs/<time>-dev/` folder it names.

A first attempt at W2-fade and W3 did not apply (my script's replacement changed nothing: their runs' diffs show no web file, so they tested unchanged code). The W3 one failed anyway, on the fade check, on unchanged code: explained and fixed in `cc3bed5` (the check read `data-cut` between the scroll and its event). W2 and W2-fade and W3 were then run again (below), after that fix. W1, F1 and F3 ran before `cc3bed5`, which touched only the fade check and PmTabs' re-measure.

## W1: The shell content capped again (`max-width: var(--content-w)` on `.shell__content`).

```diff
diff --git a/web/src/shared/layout/AppShell.vue b/web/src/shared/layout/AppShell.vue
index 2bf61f7..e90e830 100644
--- a/web/src/shared/layout/AppShell.vue
+++ b/web/src/shared/layout/AppShell.vue
@@ -201,6 +201,7 @@ function skipToContent(): void {
 .shell__content {
   flex: 1;
   width: 100%;
+  max-width: var(--content-w);
   padding: var(--page-gutter);
   outline: none;
 }
```

```
1) [desktop] › e2e/slate-tabs.spec.ts:277:1 › Pedram's look: the page fills the width, the tab row, the checklist accordion, one primary, the phone's bell (W1–W3, F1, F3) 

    Error: 1920: the content reaches the window's right edge

    expect(received).toBeGreaterThan(expected)

    Expected: > 1918
    Received:   1400

      307 |         content.x + content.width,
      308 |         `${width}: the content reaches the window's right edge`,
    > 309 |       ).toBeGreaterThan(width - 2)
          |         ^
      310 |       expect(header.width, `${width}: the header card fills the content`).toBeGreaterThan(
      311 |         content.width - 2 * 32 - 2,
      312 |       )
        at /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/e2e/slate-tabs.spec.ts:309:9

1 failed
    [desktop] › e2e/slate-tabs.spec.ts:277:1 › Pedram's look: the page fills the width, the tab row, the checklist accordion, one primary, the phone's bell (W1–W3, F1, F3) 
  1 skipped
  6 passed (25.3s)
e2e: exit 1; full output, results and failure traces in web/test-results/runs/2026-11-25T18-15-33-911Z-dev
```

## W2: The tab row's scrollbar back (`scrollbar-width: thin`).

```diff
diff --git a/web/src/shared/design-system/PmTabs.vue b/web/src/shared/design-system/PmTabs.vue
index a7b7992..58d57ba 100644
--- a/web/src/shared/design-system/PmTabs.vue
+++ b/web/src/shared/design-system/PmTabs.vue
@@ -39,7 +39,7 @@ async function showOpen(): Promise<void> {
   if (tab.left < box.left + fade) row.scrollLeft -= box.left + fade - tab.left
   else if (tab.right > box.right - fade) row.scrollLeft += tab.right - (box.right - fade)
 }
-watch(model, showOpen)
+watch(model, () => void showOpen().then(measure))
 
 /*
  * CH-001 Pedram's look W2: no scrollbar is drawn on the tab row. When the tabs do not fit, the row
@@ -134,7 +134,7 @@ onBeforeUnmount(() => {
   gap: var(--sp-6);
   overflow-x: auto;
   overflow-y: hidden;
-  scrollbar-width: none;
+  scrollbar-width: thin;
   border-bottom: var(--hairline) solid var(--border);
 }
 .pm-tabs__list::-webkit-scrollbar {
```

```
1) [desktop] › e2e/slate-tabs.spec.ts:290:1 › Pedram's look: the page fills the width, the tab row, the checklist accordion, one primary, the phone's bell (W1–W3, F1, F3) 

    Error: 1920: the row hides its scrollbar

    expect(received).toBe(expected) // Object.is equality

    Expected: "none"
    Received: "thin"

      345 |       const row = await tabRow(page)
      346 |       expect(row.bar, `${width}: no scrollbar drawn`).toBe(0)
    > 347 |       expect(row.scrollbar, `${width}: the row hides its scrollbar`).toBe('none')
          |                                                                      ^
      348 |       if (width === 1920) {
      349 |         expect(row.overflows, '1920: all tabs fit').toBe(false)
      350 |         expect(row.cut, '1920: nothing cut, no fade').toBe('none')
        at /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/e2e/slate-tabs.spec.ts:347:70






  2) [phone] › e2e/slate-tabs.spec.ts:290:1 › Pedram's look: the page fills the width, the tab row, the checklist accordion, one primary, the phone's bell (W1–W3, F1, F3) 

    Error: phone: the row hides its scrollbar

    expect(received).toBe(expected) // Object.is equality

    Expected: "none"
    Received: "thin"

      415 |     const row = await tabRow(page)
      416 |     expect(row.bar, 'phone: no scrollbar drawn').toBe(0)
    > 417 |     expect(row.scrollbar, 'phone: the row hides its scrollbar').toBe('none')
          |                                                                 ^
      418 |     expect(row.overflows, 'phone: the row is cut').toBe(true)
      419 |     expect(row.cut, 'phone: cut at the end').toBe('end')
      420 |     await openTab(page, 'delivery')
        at /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/e2e/slate-tabs.spec.ts:417:65

2 failed
    [desktop] › e2e/slate-tabs.spec.ts:290:1 › Pedram's look: the page fills the width, the tab row, the checklist accordion, one primary, the phone's bell (W1–W3, F1, F3) 
    [phone] › e2e/slate-tabs.spec.ts:290:1 › Pedram's look: the page fills the width, the tab row, the checklist accordion, one primary, the phone's bell (W1–W3, F1, F3) 
  1 skipped
  5 passed (23.8s)
e2e: exit 1; full output, results and failure traces in web/test-results/runs/2026-11-25T18-20-05-600Z-dev
```

## W2 fade: The end fade never set (`cutEnd.value = false`).

```diff
diff --git a/web/src/shared/design-system/PmTabs.vue b/web/src/shared/design-system/PmTabs.vue
index a7b7992..3e1d8b9 100644
--- a/web/src/shared/design-system/PmTabs.vue
+++ b/web/src/shared/design-system/PmTabs.vue
@@ -39,7 +39,7 @@ async function showOpen(): Promise<void> {
   if (tab.left < box.left + fade) row.scrollLeft -= box.left + fade - tab.left
   else if (tab.right > box.right - fade) row.scrollLeft += tab.right - (box.right - fade)
 }
-watch(model, showOpen)
+watch(model, () => void showOpen().then(measure))
 
 /*
  * CH-001 Pedram's look W2: no scrollbar is drawn on the tab row. When the tabs do not fit, the row
@@ -55,7 +55,7 @@ function measure(): void {
   // Right to left, scrollLeft runs from 0 down to -room.
   const at = Math.abs(list.scrollLeft)
   cutStart.value = room > 1 && at > 1
-  cutEnd.value = room > 1 && at < room - 1
+  cutEnd.value = false
 }
 onMounted(() => {
   list = bar.value?.querySelector<HTMLElement>('[role="tablist"]') ?? null
```

```
1) [desktop] › e2e/slate-tabs.spec.ts:290:1 › Pedram's look: the page fills the width, the tab row, the checklist accordion, one primary, the phone's bell (W1–W3, F1, F3) 

    Error: 1280: Overview open, cut at the end

    expect(received).toBe(expected) // Object.is equality

    Expected: "end"
    Received: "none"

      351 |       } else if (row.overflows) {
      352 |         // Cut: the fade is at the cut edge, and the open tab is kept clear of it.
    > 353 |         expect(row.cut, `${width}: Overview open, cut at the end`).toBe('end')
          |                                                                    ^
      354 |         await openTab(page, 'distribution')
      355 |         expect
      356 |           .poll(async () => (await tabRow(page)).cut, {
        at /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/e2e/slate-tabs.spec.ts:353:68






  2) [phone] › e2e/slate-tabs.spec.ts:290:1 › Pedram's look: the page fills the width, the tab row, the checklist accordion, one primary, the phone's bell (W1–W3, F1, F3) 

    Error: phone: cut at the end

    expect(received).toBe(expected) // Object.is equality

    Expected: "end"
    Received: "none"

      417 |     expect(row.scrollbar, 'phone: the row hides its scrollbar').toBe('none')
      418 |     expect(row.overflows, 'phone: the row is cut').toBe(true)
    > 419 |     expect(row.cut, 'phone: cut at the end').toBe('end')
          |                                              ^
      420 |     await openTab(page, 'delivery')
      421 |     expect
      422 |       .poll(async () => (await tabRow(page)).cut, { message: 'phone: cut at both ends' })
        at /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/e2e/slate-tabs.spec.ts:419:46

2 failed
    [desktop] › e2e/slate-tabs.spec.ts:290:1 › Pedram's look: the page fills the width, the tab row, the checklist accordion, one primary, the phone's bell (W1–W3, F1, F3) 
    [phone] › e2e/slate-tabs.spec.ts:290:1 › Pedram's look: the page fills the width, the tab row, the checklist accordion, one primary, the phone's bell (W1–W3, F1, F3) 
  1 skipped
  5 passed (26.9s)
e2e: exit 1; full output, results and failure traces in web/test-results/runs/2026-11-25T18-20-29-865Z-dev
```

## W3: Every phase open at first (no default phase).

```diff
diff --git a/web/src/doors/slate/ProjectChecklist.vue b/web/src/doors/slate/ProjectChecklist.vue
index 0c3b61e..5c08f9c 100644
--- a/web/src/doors/slate/ProjectChecklist.vue
+++ b/web/src/doors/slate/ProjectChecklist.vue
@@ -44,7 +44,7 @@ const open = ref(new Set<string>())
 watch(
   () => props.project.id,
   () => {
-    open.value = new Set([phaseOfStage(props.project.stage)])
+    open.value = new Set((slate.meta?.checklist ?? []).map((p) => p.phase))
   },
   { immediate: true },
 )
```

```
1) [desktop] › e2e/slate-tabs.spec.ts:290:1 › Pedram's look: the page fills the width, the tab row, the checklist accordion, one primary, the phone's bell (W1–W3, F1, F3) 

    Error: financing

    expect(locator).toHaveAttribute(expected) failed

    Locator:  getByTestId('checklist').getByTestId('check-phase-toggle-financing')
    Expected: "false"
    Received: "true"
    Timeout:  10000ms

    Call log:
      - financing getByTestId('checklist').getByTestId('check-phase-toggle-financing') with timeout 10000ms
      - waiting for getByTestId('checklist').getByTestId('check-phase-toggle-financing')
        24 × locator resolved to <button type="button" data-v-3ad55067="" aria-expanded="true" class="check__toggle" aria-controls="v-17-financing" data-test="check-phase-toggle-financing">…</button>
           - unexpected value "true"


      440 |   await expect(toggle('development')).toHaveAttribute('aria-expanded', 'true')
      441 |   for (const phase of PHASES.slice(1)) {
    > 442 |     await expect(toggle(phase), phase).toHaveAttribute('aria-expanded', 'false')
          |                                        ^
      443 |   }
      444 |   await expect(page.getByTestId('check-dev_deck')).toBeVisible()
      445 |   await expect(page.getByTestId('check-fin_topsheet')).toBeHidden()
        at /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/e2e/slate-tabs.spec.ts:442:40






  2) [desktop] › e2e/slate-tabs.spec.ts:527:1 › each audience reaches everything it sees today, behind its tabs (Rule 0, plan §1–§2) 

    Error: expect(locator).toHaveAttribute(expected) failed

    Locator:  getByTestId('check-phase-toggle-financing')
    Expected: "true"
    Received: "false"
    Timeout:  10000ms

    Call log:
      - Expect "toHaveAttribute" getByTestId('check-phase-toggle-financing') with timeout 10000ms
      - waiting for getByTestId('check-phase-toggle-financing')
        24 × locator resolved to <button type="button" data-v-3ad55067="" class="check__toggle" aria-expanded="false" aria-controls="v-11-financing" data-test="check-phase-toggle-financing">…</button>
           - unexpected value "false"


      590 |   const phaseToggle = x.page.getByTestId('check-phase-toggle-financing')
      591 |   await phaseToggle.click()
    > 592 |   await expect(phaseToggle).toHaveAttribute('aria-expanded', 'true')
          |                             ^
      593 |   await expect(x.page.getByTestId('check-fin_topsheet')).toBeVisible()
      594 |   await expect(x.page.getByTestId('check-fin_topsheet')).toBeDisabled()
      595 |   await phaseToggle.click()
        at /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/e2e/slate-tabs.spec.ts:592:29








  3) [phone] › e2e/slate-tabs.spec.ts:290:1 › Pedram's look: the page fills the width, the tab row, the checklist accordion, one primary, the phone's bell (W1–W3, F1, F3) 

    Error: financing

    expect(locator).toHaveAttribute(expected) failed

    Locator:  getByTestId('checklist').getByTestId('check-phase-toggle-financing')
    Expected: "false"
    Received: "true"
    Timeout:  10000ms

    Call log:
      - financing getByTestId('checklist').getByTestId('check-phase-toggle-financing') with timeout 10000ms
      - waiting for getByTestId('checklist').getByTestId('check-phase-toggle-financing')
        24 × locator resolved to <button type="button" data-v-3ad55067="" aria-expanded="true" class="check__toggle" aria-controls="v-14-financing" data-test="check-phase-toggle-financing">…</button>
           - unexpected value "true"


      440 |   await expect(toggle('development')).toHaveAttribute('aria-expanded', 'true')
      441 |   for (const phase of PHASES.slice(1)) {
    > 442 |     await expect(toggle(phase), phase).toHaveAttribute('aria-expanded', 'false')
          |                                        ^
      443 |   }
      444 |   await expect(page.getByTestId('check-dev_deck')).toBeVisible()
      445 |   await expect(page.getByTestId('check-fin_topsheet')).toBeHidden()
        at /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/e2e/slate-tabs.spec.ts:442:40

3 failed
    [desktop] › e2e/slate-tabs.spec.ts:290:1 › Pedram's look: the page fills the width, the tab row, the checklist accordion, one primary, the phone's bell (W1–W3, F1, F3) 
    [desktop] › e2e/slate-tabs.spec.ts:527:1 › each audience reaches everything it sees today, behind its tabs (Rule 0, plan §1–§2) 
    [phone] › e2e/slate-tabs.spec.ts:290:1 › Pedram's look: the page fills the width, the tab row, the checklist accordion, one primary, the phone's bell (W1–W3, F1, F3) 
  1 skipped
  4 passed (53.0s)
e2e: exit 1; full output, results and failure traces in web/test-results/runs/2026-11-25T18-20-57-253Z-dev
```

## F1: Share with client not primary (`variant="primary"` removed).

```diff
diff --git a/web/src/doors/slate/ProjectPage.vue b/web/src/doors/slate/ProjectPage.vue
index 652f709..d8eda44 100644
--- a/web/src/doors/slate/ProjectPage.vue
+++ b/web/src/doors/slate/ProjectPage.vue
@@ -265,7 +265,6 @@ async function restore(): Promise<void> {
         <PmButton
           v-if="project?.can.share"
           :icon="Share2"
-          variant="primary"
           :icon-only="isPhone"
           :label="isPhone ? t('share.open') : undefined"
           data-test="project-share"
```

```
1) [desktop] › e2e/slate-tabs.spec.ts:277:1 › Pedram's look: the page fills the width, the tab row, the checklist accordion, one primary, the phone's bell (W1–W3, F1, F3) 

    Error: expect(locator).toHaveCount(expected) failed

    Locator:  locator('.pm-page-header__actions').locator('.pm-button--primary')
    Expected: 1
    Received: 0
    Timeout:  10000ms

    Call log:
      - Expect "toHaveCount" locator('.pm-page-header__actions').locator('.pm-button--primary') with timeout 10000ms
      - waiting for locator('.pm-page-header__actions').locator('.pm-button--primary')
        24 × locator resolved to 0 elements
           - unexpected value "0"


      293 |     // F1: Share with client is the page's one primary button; Archive the outlined danger one.
      294 |     const actions = page.locator('.pm-page-header__actions')
    > 295 |     await expect(actions.locator('.pm-button--primary')).toHaveCount(1)
          |                                                          ^
      296 |     await expect(page.getByTestId('project-share')).toHaveClass(/pm-button--primary/)
      297 |     await expect(page.getByTestId('project-archive')).toHaveClass(/pm-button--danger/)
      298 |
        at /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/e2e/slate-tabs.spec.ts:295:58

1 failed
    [desktop] › e2e/slate-tabs.spec.ts:277:1 › Pedram's look: the page fills the width, the tab row, the checklist accordion, one primary, the phone's bell (W1–W3, F1, F3) 
  1 skipped
  6 passed (37.0s)
e2e: exit 1; full output, results and failure traces in web/test-results/runs/2026-11-25T18-17-26-275Z-dev
```

## F3: Archive with its words on phones again (icon-only removed).

```diff
diff --git a/web/src/doors/slate/ProjectPage.vue b/web/src/doors/slate/ProjectPage.vue
index 652f709..d326f67 100644
--- a/web/src/doors/slate/ProjectPage.vue
+++ b/web/src/doors/slate/ProjectPage.vue
@@ -277,11 +277,9 @@ async function restore(): Promise<void> {
           :icon="Archive"
           variant="danger"
           :loading="busy"
-          :icon-only="isPhone"
-          :label="isPhone ? t('slate.project.archive') : undefined"
           data-test="project-archive"
           @click="archive"
-          >{{ isPhone ? '' : t('slate.project.archive') }}</PmButton
+          >{{ t('slate.project.archive') }}</PmButton
         >
         <PmButton
           v-if="project?.can.restore"
```

```
1) [phone] › e2e/slate-tabs.spec.ts:277:1 › Pedram's look: the page fills the width, the tab row, the checklist accordion, one primary, the phone's bell (W1–W3, F1, F3) 

    Error: project-archive: icon only

    expect(locator).toHaveClass(expected) failed

    Locator: getByTestId('project-archive')
    Expected pattern: /pm-button--icon-only/
    Received string:  "pm-button pm-button--danger pm-button--md"
    Timeout: 10000ms

    Call log:
      - project-archive: icon only getByTestId('project-archive') with timeout 10000ms
      - waiting for getByTestId('project-archive')
        24 × locator resolved to <button type="button" data-v-f20f4b1c="" data-v-35db6c05="" data-test="project-archive" class="pm-button pm-button--danger pm-button--md">…</button>
           - unexpected value "pm-button pm-button--danger pm-button--md"


      380 |       const button = page.getByTestId(test)
      381 |       await expect(button, test).toBeVisible()
    > 382 |       await expect(button, `${test}: icon only`).toHaveClass(/pm-button--icon-only/)
          |                                                  ^
      383 |       await expect(button, `${test}: its name`).toHaveAccessibleName(new RegExp(name, 'i'))
      384 |       await expect(button, `${test}: its tooltip`).toHaveAttribute('title', new RegExp(name, 'i'))
      385 |     }
        at /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/e2e/slate-tabs.spec.ts:382:50

1 failed
    [phone] › e2e/slate-tabs.spec.ts:277:1 › Pedram's look: the page fills the width, the tab row, the checklist accordion, one primary, the phone's bell (W1–W3, F1, F3) 
  1 skipped
  6 passed (36.7s)
e2e: exit 1; full output, results and failure traces in web/test-results/runs/2026-11-25T18-18-03-773Z-dev
```
