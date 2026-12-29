---
paths:
  - 'tests/**'
---

# Tests

## Tests share one database per parallel worker

Pest runs with `--parallel`. Each worker restores the dump ONCE and then runs many test
files in it, in an order paratest decides at runtime. Rows a test leaves behind are visible
to every later test in that worker, and which files share a worker changes run to run. A
test that passes alone and in its own file can still fail in CI.

When writing or fixing a test:

- Never assert an absolute count on a shared fixture. Read the baseline first, assert the delta.
- Never select a row by hard-coded id (`Pallet::find(4)`) or bare `first()`. Query for the
  invariants your assertions actually need, and exclude rows already used.
- Set the preconditions your assertions depend on instead of assuming the fixture arrives clean.
- Build fixtures through the `tests/Pest.php` helpers (`createGroup`, `createOrganisation`,
  `createShop`, ...), never through a bare model factory. The helpers return the FIRST row of
  their kind, so a factory-made half-seeded Group or Organisation left behind by any earlier
  file becomes the one every later test gets, and the failure surfaces far from its cause.
- Unit tests must not write to the database. A hand-rolled transaction is not enough of a
  guard: anything written on another connection, or in a job, survives the rollback.
- Reset any process-wide static you rely on (e.g. model auditing) inside the test itself.

A red CI run is usually several unrelated causes at once, and `--stop-on-defect` hides the
rest. Fix the one that fails every run first, then re-read the log.

## Restore the database once per file, never in beforeEach
`loadDB()` belongs in `beforeAll`. A file whose tests each need a clean database calls `loadDBWithWebsite()` in `beforeEach`: it creates the file's shop and website once and rolls every test back in a transaction. When the fixture differs (a dropshipping shop, whose website is created differently), use `loadDB()` in `beforeAll` and `rollBackDatabaseAfter($this)` in `beforeEach`. Restoring in `beforeEach` cost about 15 seconds per test in CI, a fifth of the whole run (Dec 2026). `loadDB()` copies a template database (`aiku_test_template_<hash>`) that is rebuilt by itself when `aiku.dump` changes; dropping it is safe, the next run builds it again.

A file that starts from `createShop()`, `createOwnShop()`, `createOrganisation()` or `createAdminGuest()` calls `loadDBWithShop()` instead of `loadDB()`: the database already holds the group, the acme organisation, its admin and one shop, which takes over ten seconds to create. That template (`aiku_test_template_shop_*`, tests/Support/TestDatabase.php) is built again by itself when a file that took part in creating it changes, and once a day. A test that needs an empty database, or creates the first group itself, stays on `loadDB()`.

Tests that do not depend on each other (`->depends()`) end their `beforeEach` with `rollBackDatabaseAfter($this)`: what a test leaves behind slows all the later ones, and the last tests of MasterUnitLabelCascadeTest took 25 seconds instead of one. Create the shared fixtures before that line, so they are created once.

In a describe block that opens its own transaction, create the shop, warehouse and products before DB::beginTransaction(): created after it, they are rolled back and built again for every test. Tests never call the internet: fake the calls, and use Http::preventStrayRequests() where code reaches a marketplace.

Routes are registered once per test process (`WithCachedRoutes` in tests/Pest.php, and the guard in RouteServiceProvider).

The Dispatching*Test files (set up by `setUpDispatchingTest($this)`) hold the hydrators that count for a whole group, organisation, shop or customer until each test ends (`holdStatisticsUntilTheTestEnds($this)`, tests/Support/HeldStatisticsQueue.php). A test there that checks one of those counters calls `runHeldStatistics()` first.

## Big test files are split by topic; add to the topic file
ChatTest.php, ProcurementTest.php, ProductionTest.php, TicketsTest.php, InventoryTest.php and DispatchingTest.php no longer exist. Dispatching tests live in tests/Feature/Dispatching{DeliveryNotes,Picking,Waiting,Packing,Carriers,Returns,Reports,Pages}Test.php, with shared helpers in tests/Support/DispatchingHelpers.php. Chat tests live in tests/Feature/Chat{Session,Queries,Queue,Inbox,Permissions,Gmail,EmailReply,Whatsapp,Triage,Ai,StaffMessaging,StaffTasks}Test.php, production tests in tests/Feature/Production{Setup,Floor,Steps,Payroll,Stock,Board,Families}Test.php, inventory tests in tests/Feature/Inventory{Warehouse,Ui,Maintenance,Barcodes,Costs,Discontinue,Stock}Test.php (every ->depends chain stays in InventoryWarehouseTest), tickets tests in tests/Feature/Tickets{Lifecycle,Access,Attachments,Qa,Board,Notifications,Integrations}Test.php and procurement tests in tests/Feature/Procurement*Test.php, with shared helpers in tests/Support/{Chat,Production,Procurement,Inventory}Helpers.php (require_once). The chained ->depends('create production') tests all stay in ProductionSetupTest. Add a new test to the file for its topic and a shared helper to the Support file; never recreate the old monolith. Keep files under ~2,000 lines so paratest balances and a change only reruns a small chunk. Each file builds its own fixtures (createShop/createCustomer($this->shop)); never borrow ChatSession::find(1), Model::first() or inRandomOrder() rows another file may have left.

## Never pipe php artisan test into tail/head
The Pest browser plugin starts `playwright run-server`, which outlives the test run and keeps the inherited stdout open. `php artisan test ... | tail` then never gets EOF and looks hung for good, even after the tests finished in seconds. Redirect to a file instead (`> test.log 2>&1 < /dev/null`) and read the file. Run only one test process at a time: each run drops and restores aiku_test, so a second run kills the first one's restore ("terminating connection due to administrator command").
