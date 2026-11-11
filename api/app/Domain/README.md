# app/Domain

One folder per domain: Identity, Tenancy, Platform, Sicala, Slate, ProjectDepth, Greenlight, Content,
Social, ExecutiveProducer, Crew (`docs/00-MASTER-ARCHITECTURE.md` §5). The layout inside each domain
is set out in `docs/02-CONVENTIONS.md` (Models, Actions, Services, Policies, Http, Sicala/Tools, …).

A domain reads another domain's data only through that domain's `Services/` classes (STANDARDS §5.1).

**Empty until phase 1.** P0-01 creates no domain code. An architecture test
(`tests/ArchTest.php`) fails if a PHP file appears here before phase 1 replaces that test.
