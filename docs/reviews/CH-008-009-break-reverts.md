# CH-008 and CH-009 — break-reverts (verbatim)

Each: one piece of code broken in place, the test named run, the file restored from a copy and the test run again. All ten caught.

### CH008-BR1: visible() without the group branch

Broken: `app/Domain/Slate/Services/ProjectAccess.php`. Test: `tests/Feature/Groups/GroupAccessTest.php`.

```
$ php vendor/bin/pest tests/Feature/Groups/GroupAccessTest.php   # broken
  ⨯ a member in a group on a project reaches it everywhere: board, page… 0.98s  
  ⨯ C1: a removed (soft-deleted) group gives nothing, though its rows s… 0.06s  
  ⨯ C2: a disabled membership gets nothing through a group from that mo… 0.06s  
  Failed asserting that false is true.
  Failed asserting that false is true.
  Failed asserting that false is true.
  Tests:    3 failed, 5 passed (35 assertions)

$ # restored
  Tests:    8 passed (49 assertions)
```

### CH008-BR2: sees() without the group branch

Broken: `app/Domain/Slate/Services/ProjectAccess.php`. Test: `tests/Feature/Groups/GroupAccessTest.php`.

```
$ php vendor/bin/pest tests/Feature/Groups/GroupAccessTest.php   # broken
  ⨯ a member in a group on a project reaches it everywhere: board, page… 0.99s  
  ⨯ C1: a removed (soft-deleted) group gives nothing, though its rows s… 0.07s  
  ⨯ C2: a disabled membership gets nothing through a group from that mo… 0.08s  
Failed asserting that actual size 2 matches expected size 1.
Failed asserting that actual size 2 matches expected size 1.
Failed asserting that actual size 2 matches expected size 1.
  Tests:    3 failed, 5 passed (32 assertions)

$ # restored
  Tests:    8 passed (49 assertions)
```

### CH008-BR3: the G2 check (owners, admins, members only) removed

Broken: `app/Domain/Tenancy/Actions/ManageGroups.php`. Test: `tests/Feature/Groups/GroupsTest.php`.

```
$ php vendor/bin/pest tests/Feature/Groups/GroupsTest.php   # broken
  ⨯ G2: owners, admins and members join a group; an external, a disable… 0.08s  
  Expected response status code [422] but received 200.
Failed asserting that 200 is identical to 422.
  Tests:    1 failed, 7 passed (52 assertions)

$ # restored
  Tests:    8 passed (61 assertions)
```

### CH008-BR4: the C2 role check removed from the access rule (the plan's BR4, the company match, cannot fail: the database keys already hold it)

Broken: `app/Domain/Slate/Services/OnProject.php`. Test: `tests/Feature/Groups/GroupAccessTest.php`.

```
$ php vendor/bin/pest tests/Feature/Groups/GroupAccessTest.php   # broken
  ⨯ C2: even with its row left in a group, an external gets nothing thr… 0.08s  
  Failed asserting that true is false.
  Tests:    1 failed, 7 passed (49 assertions)

$ # restored
  Tests:    8 passed (49 assertions)
```

### CH008-BR5: Greenlight's recipients not switched to OnProject

Broken: `app/Domain/Slate/Services/GreenlightProjects.php`. Test: `tests/Feature/Groups/GroupPeopleTest.php`.

```
$ php vendor/bin/pest tests/Feature/Groups/GroupPeopleTest.php   # broken
  ⨯ Greenlight's recipients include the people a group brings (live gro… 0.04s  
  Failed asserting that two arrays are equal.
  Tests:    1 failed, 2 passed (9 assertions)

$ # restored
  Tests:    3 passed (9 assertions)
```

### CH008-BR6: C1: a removed group still counted

Broken: `app/Domain/Slate/Services/OnProject.php`. Test: `tests/Feature/Groups/GroupAccessTest.php`.

```
$ php vendor/bin/pest tests/Feature/Groups/GroupAccessTest.php   # broken
  ⨯ C1: a removed (soft-deleted) group gives nothing, though its rows s… 0.19s  
  Failed asserting that true is false.
  Tests:    1 failed, 7 passed (49 assertions)

$ # restored
  Tests:    8 passed (49 assertions)
```

### CH009-BR1: F11c: the Prod type filter ignored

Broken: `app/Domain/Slate/Services/ProjectQuery.php`. Test: `tests/Feature/Slate/ProductionTypeTest.php`.

```
$ php vendor/bin/pest tests/Feature/Slate/ProductionTypeTest.php   # broken
  ⨯ c: filter[prodType] lists each type; an old filter[coprod]=yes|no i… 0.04s  
  Failed asserting that two arrays are identical.
  Tests:    1 failed, 7 passed (52 assertions)

$ # restored
  Tests:    8 passed (63 assertions)
```

### CH009-BR2: F11e: the type set on every invite, the box ignored

Broken: `app/Domain/Slate/Actions/ManagePartnerships.php`. Test: `tests/Feature/Slate/ProductionTypeTest.php`.

```
$ php vendor/bin/pest tests/Feature/Slate/ProductionTypeTest.php   # broken
  ⨯ e: inviting a partner with setCoproduction makes a Proprietary proj… 0.12s  
  Failed asserting that two strings are identical.
  Tests:    1 failed, 7 passed (62 assertions)

$ # restored
  Tests:    8 passed (63 assertions)
```

### CH009-BR3: F11f: the type added to the public page

Broken: `app/Domain/Slate/Http/Resources/PublicProjectResource.php`. Test: `tests/Feature/Slate/ProductionTypeTest.php`.

```
$ php vendor/bin/pest tests/Feature/Slate/ProductionTypeTest.php   # broken
  ⨯ f: an external never receives it; a public share page and a showcas… 0.09s  
  Tests:    1 failed, 7 passed (55 assertions)

$ # restored
  Tests:    8 passed (63 assertions)
```

### CH009-BR4: F11b: a partner may change it

Broken: `app/Domain/Slate/Http/Requests/ProjectRequest.php`. Test: `tests/Feature/Slate/ProductionTypeTest.php`.

```
$ php vendor/bin/pest tests/Feature/Slate/ProductionTypeTest.php   # broken
  ⨯ b: a partner with edit sees it but may not change it (422, nothing…  0.08s  
  Expected response status code [422] but received 200.
Failed asserting that 200 is identical to 422.
  Tests:    1 failed, 7 passed (59 assertions)

$ # restored
  Tests:    8 passed (63 assertions)
```

