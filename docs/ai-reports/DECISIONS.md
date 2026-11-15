# Decisions

Decisions taken while executing a plan that AGENTS.md and the rule files did not
cover. Each records what was decided, why, and the proposed AGENTS.md change.

---

## D-2026-11-14-01 — `companies.name` is unique (business rule, new)

**Decided:** `companies.name` carries a UNIQUE index. Two companies may not share
a name. Landed as `database/migrations/2026_10_31_222317_make_companies_name_unique.php`.

**Why:** `CompanyDuplicateException` and the write repository's duplicate
translation already existed, but `companies.name` was declared `->index()` when
the table was created, so nothing enforced uniqueness — the conflict path was
detection with no constraint behind it. The developer confirmed the constraint
should be live.

**Consequences the developer accepted:**

- Applying it **refuses an install that already holds duplicate names.** The
  statement fails; duplicates are not removed, because deleting customer rows is
  not a migration's decision to make.
- The comparison follows the column's collation (`utf8mb4_unicode_ci`), so `Acme`
  and `acme` collide. This matches P5 (natural keys, case-insensitive).
- A submission that previously succeeded can now be rejected.

**Not covered by any existing rule.** Rules 05/06 govern ports and entities; P5
covers matching seeded rows by natural key, not *declaring* one. A uniqueness rule
enforced by a database index belongs in the schema, and this is the first such
rule in this project that is not a technical constraint (foreign keys, join
tables).

**Proposed AGENTS.md change:** add to PROJECT CONVENTIONS, after P5:

> **P17 NATURAL-KEY UNIQUENESS IS A SCHEMA CONSTRAINT:** a business rule stating
> that a value identifies one row (a company name, an account email) is enforced
> by a UNIQUE index, not only by an application check. The adapter translates the
> rejection into the module's conflict exception; the Service catches that and
> returns a failure Result. A rule enforced only in application code races between
> two concurrent writers.

---

## D-2026-11-14-02 — the `$wpdb` duplicate check matches message text

**Decided:** `BaseRepository::throwIfDuplicate()` recognises a rejected unique key
by testing `$wpdb->last_error` for the SQLSTATE `23000` or MySQL's
`Duplicate entry` phrase, rather than by an error number.

**Why:** `$wpdb` exposes no error code. WordPress reads `mysqli_errno()` into a
local variable for its own reconnect logic (`wp-includes/class-wpdb.php:2270-2273`)
and never stores it on the object. Verified in the WordPress source rather than
assumed. `last_error` is the only channel available.

**Trade-off accepted:** the Fluent builder's path (`WpFluentQueryBuilder`) uses
error **1062**, which is exact; this path matches text, which is localised and
reworded between MySQL versions. The check is confined to one method so the
weakness has one home.

**Proposed AGENTS.md change:** note under D7 that `$wpdb` repositories detect
duplicates from `last_error`, since no error code is exposed, and that this is the
one sanctioned exception to "never match on driver message text".

---

## D-2026-11-14-03 — a shared `BaseRepository` may not demand a connection

**Decided:** `BaseRepository::__construct()` takes `?wpdb $wpdb = null` and
resolves the global lazily, rather than requiring a handle.

**Why:** the container builds every repository during a provider's `register()`,
which runs before WordPress has loaded `$wpdb`. A required handle would make every
repository unbuildable at that point. This follows the pattern
`LeadWriteRepository` and `LeadNoteWriteRepository` already establish.

**Proposed AGENTS.md change:** none. This is an application of the existing
"Reading `framework/` … is always allowed" plus the DI mandate; it is recorded here
only because it is the reason the shared base changed shape.

---

## D-2026-11-14-04 — five `BaseRepository` subclasses are knowingly left broken

**Decided:** `ActivityWriteRepository`, `AuthWriteRepository`,
`ContactWriteRepository`, `DealWriteRepository` and `PipelineWriteRepository` were
not updated for the new base constructor, so they cannot be constructed.

**Why:** the plan names three Company files and no others, and AGENTS.md's STRICT
SCOPE ADHERENCE forbids refactoring code the prompt did not name. All five were
**already** dead: they extend `BaseRepository` with `parent::__construct($model)`
against Eloquent models, `app/Models/` does not exist, and two import
`Illuminate\Database\QueryException` / `Illuminate\Support\Facades\DB`.

**Consequence:** this is a real, separate JOB C task, not a completed refactoring.
It is recorded here so it is not mistaken for done.

**Proposed AGENTS.md change:** none. This is a scope decision, not an architectural
one.

---

## D-2026-11-15-01 — the five dead adapters are re-pointed but not repaired

**Step:** `core/01-repository-split-refactor`.
**Type:** RULE CONFLICT (brief vs. A10/H2).

**Situation:** the brief instructs "fix the 5 dead adapters" by removing the Eloquent model
from their constructors and aligning them with the `$wpdb` pattern. They are not
constructor-broken. Their bodies are Eloquent calls — `fill()`, `save()`, `toArray()`,
`refresh()`, `getAttributes()`, `DB::transaction()`, pivot `syncWithoutDetaching()` — and
both `app/Models/` and `vendor/illuminate/` do not exist in this plugin. Removing the
constructor argument leaves five classes that still reference five unresolvable model
classes and an uninstalled package. `ContactWriteRepository` alone has 17 Eloquent call
sites, plus pivot read/write and transaction semantics to rebuild by hand.

**Options considered:** (a) rewrite all five as `$wpdb` adapters; (b) re-point the
inheritance only and leave the bodies dead; (c) delete them as unreferenced dead code;
(d) leave them entirely untouched.

**Decision:** (b), after the developer chose "skip them, ship the rest" when the conflict
was raised. Their `extends` and `use` name `BaseWriteRepository` so the rename leaves no
dangling reference — without that, deleting `BaseRepository` would have moved their failure
from first-construct to class-load, widening it. Bodies unchanged.

**Basis:** A9 precedence 1 (the developer's explicit instruction in the current brief, within
scope) over A10-H2; §6 SCOPE forbids inventing five query implementations the brief never
described.

**Impact:** five files, two lines each; fully reversible. No runtime change — nothing binds
any of the five.

**Proposed AGENTS.md change:** none. This is a scope decision, not an architectural one.

**Status:** OPEN — the real repair is a separate JOB C task, one module at a time.

---

## D-2026-11-15-02 — `AbstractWpRepository` replaces `BaseRepository` as the D4 base

**Step:** `core/01-repository-split-refactor`.
**Type:** RULE CONFLICT (§4 D4 vs. the brief).

**Situation:** §4 D4 read "the abstract base stays `BaseRepository`". The brief renames that
class and installs `AbstractWpRepository` as the root of a three-class hierarchy.

**Options considered:** keep D4 and decline the rename; or follow the brief and rewrite D4.

**Decision:** followed the brief. D4 rewritten to name `AbstractWpRepository` as the root,
extended by `BaseWriteRepository` and `BaseReadRepository`.

**Basis:** A9 precedence 1 — the brief names this change explicitly. A16's "no rule file,
AGENTS.md, skill or plan edited" is overridden by the brief authorising exactly these files.

**Impact:** `AGENTS.md` §4, §9, §14 and `03`/`04`/`06`; reversible.

**Proposed AGENTS.md change:** none beyond the edit itself; the developer should confirm the
new D4 wording.

**Status:** OPEN.

---

## D-2026-11-15-03 — `$table` is a per-call argument, not a constructor property

**Step:** `core/01-repository-split-refactor`.
**Type:** GAP.

**Situation:** the brief's new method signatures take `string $table` per call. The old `03`
rule described a base whose constructor took `$table` once and held it as
`protected readonly string $table` — an API the real `BaseRepository` never had.

**Decision:** kept the brief's per-call shape, which is what the live code already did
(`$this->insert($values, self::TABLE_SUFFIX, $action)`), and rewrote the `03` BASE REPOSITORIES
section to describe the three classes as they actually are, including the ctor taking only
`?wpdb $wpdb = null`.

**Basis:** A9 precedence 5 (existing codebase convention, verified by reading) plus the brief.

**Impact:** `03` only. Reversible.

**Proposed AGENTS.md change:** none.

**Status:** OPEN.

---

## D-2026-11-15-04 — four rule files still name the deleted `BaseRepository`

**Step:** `core/01-repository-split-refactor`.
**Type:** RULE ERROR.

**Situation:** `02-framework-adapter-wordpress.txt` (lines 27, 41, 63, 65, 77),
`05-rich-domain-and-services.txt` (lines 136, 139), `09-autonomous_execution.txt` (C13) and
`11-fluent-database.txt` (lines 2, 8, 12) still reference `BaseRepository`, which this step
deleted.

**Options considered:** edit them now; or record and defer.

**Decision:** **not edited.** The brief named exactly four files (`AGENTS.md`, `03`, `04`,
`06`); A2.5 forbids editing rule files the brief did not name. Recorded here so the next
brief fixes them.

**Basis:** A2.5 and §6 SCOPE.

**Impact:** those four rule files now contain a dangling class name. This is the **one known
inconsistency left by the step**, and the reason its status is DONE_WITH_NOTES.

**Proposed AGENTS.md change:** none — the fix belongs in a follow-up brief that names those
four files.

**Status:** OPEN — needs a follow-up step.

---

## D-2026-11-15-05 — the cleanup brief's file names are paraphrases

**Step:** `core/02-repository-rules-cleanup`.
**Type:** AMBIGUOUS BRIEF.

**Situation:** the brief names `02-framework-adapter-wp.txt`, `05-error-handling.txt` and
`11-test-strategy.txt`. None of those files exists. The real files are
`02-framework-adapter-wordpress.txt`, `05-rich-domain-and-services.txt` and
`11-fluent-database.txt`.

**Options considered:** halt for confirmation; or resolve from the hit counts.

**Decision:** resolved without halting. Each of the brief's estimates (5, 2, 3) matched exactly
one real file's `BaseRepository` count, and `09-autonomous_execution.txt` with "specifically
C13" named its target precisely.

**Basis:** 09 A2.2 (a minor ambiguity never halts; take the safest standard path and record it)
and A3 (merely unclear = AMBIGUOUS BRIEF, not H7).

**Impact:** none on the result; the correct four files were edited.

**Proposed AGENTS.md change:** none.

**Status:** OPEN.

---

## D-2026-11-15-06 — six `BaseRepository` references remain in two skills

**Step:** `core/02-repository-rules-cleanup`.
**Type:** RULE ERROR.

**Situation:** the acceptance sweep for step 02 found `BaseRepository` in
`.claude/skills/module-scaffolder/SKILL.md` (lines 40, 87) and
`.claude/skills/update-action-builder/SKILL.md` (lines 70, 114, 139, 267). Line 87 instructs
scaffolding "a `final class` extending `BaseRepository`" — a class deleted in step 01. Line 114
tells the agent to verify `findRecordForUpdate()` exists in `BaseRepository` and to stop if it
does not.

**Options considered:** edit them now; or record and defer.

**Decision:** **not edited.** The brief names four rule files and describes a "documentation and
rule consistency pass" over those files; 09 A2.5 forbids editing skills the brief did not name.

**Basis:** 09 A2.5 and §6 SCOPE.

**Impact:** a scaffolding skill would today instruct an agent to extend a deleted class. Both
skills are also Laravel-flavoured and independently stale: `module-scaffolder` line 38 cites
`.claude/rules/02-framework-adapter-laravel.txt`, which does not exist in this repo, and
`update-action-builder` line 70 describes "raw Eloquent: `lockForUpdate()`, `fill()`,
`isDirty()`, `save()`". Repairing them is a review of both skills against the WordPress rule
set, not a rename.

**Proposed AGENTS.md change:** none — the fix belongs in a follow-up brief naming the skills.

**Status:** OPEN — needs a follow-up step.

---

## D-2026-11-15-07 — the mandated `system:skill-updater` tool does not exist

**Step:** `core/03-skill-files-cleanup`.
**Type:** RULE CONFLICT (brief vs. environment).

**Situation:** the plan requires `system:skill-updater` and forbids manual edits, making it the
first acceptance criterion. Four checks were all negative: no `*skill-updater*` on disk; not in
`.claude/skills/`; `~/.claude/skills/` does not exist; and the only `skill-updater` string in
`.claude/` or `~/.claude/` is this session's own transcript, i.e. the plan being read back.

**Options considered:** halt under H5; or ask the developer to authorise direct edits.

**Decision:** raised it with the developer, who chose "manual edit + fix all staleness",
widening scope from the plan's `BaseRepository`-only replacements to a full staleness review of
the two named skills.

**Basis:** 09 A9 precedence 1 (the developer's explicit instruction in the current brief,
within scope) over the brief's tool mandate.

**Impact:** both skills edited directly with `Edit`. Acceptance criterion 1 is reinterpreted as
"edited directly, no skill-updater available".

**Proposed AGENTS.md change:** none.

**Status:** OPEN.

---

## D-2026-11-15-08 — five further skills carry the same two defects

**Step:** `core/03-skill-files-cleanup`.
**Type:** RULE ERROR.

**Situation:** the acceptance sweep found `delete-action-builder`, `edit-form-builder`,
`form-builder`, `index-action` and `store-action-builder` each citing
`02-framework-adapter-laravel.txt` (does not exist) and `09-autonomous-execution.txt` (wrong
separator; the real file uses an underscore), and each mandating `Route::resource()` —
three occurrences per skill — which WordPress does not have.

**Options considered:** fix them now; or record and defer.

**Decision:** **not edited.** The plan names two skills, and the developer's widening applied to
those two. Editing five more unprompted is the scope expansion §6 SCOPE and 09 A2.5 forbid.

**Basis:** §6 SCOPE and 09 A2.5.

**Impact:** five skills still instruct agents to use routing and rule files that do not exist in
this project. Each needs the same treatment this step gave the two named ones — a rewrite
against the real code, not a search-and-replace.

**Proposed AGENTS.md change:** none — the fix belongs in a follow-up brief naming the skills.

**Status:** OPEN — needs a follow-up step.

---

## D-2026-11-15-09 — the acceptance command cannot pass, and the HALT template is coupled to section numbers

**Step:** `core/04-agents-and-rules-upgrade`.
**Type:** RULE CONFLICT (brief says two things that cannot both be true).

**Situation:** the plan's acceptance requires `git check-ignore .claude/rules .claude/skills`
to "return no matches", and the same instruction requires that local cache/temp files inside
`.claude/` be ignored. Both cannot hold. A negation rule is the only way to keep `.claude/*`
ignored while exposing the two subdirectories, and `git check-ignore` **prints the deciding
pattern even when it is a negation** (`!.claude/rules/`, exit 0). So any correct solution
produces stdout naming the rules the plan wants silent — the criterion is unsatisfiable as
written, and a literal reading would push the next agent toward `.claude/rules/`-only patterns
that anchor wrongly against nested skill paths.

A second, smaller instance of the same coupling surfaced in the plan's HALT template: it tells
the agent to "Quote the exact section in `AGENTS.md`". The new Startup Protocol is placed
*above* §1, but the heading was deliberately **not** renamed to `§0` — `CLAUDE.md` and the rule
files cite sections by number (`§2`, `§6`), so a renumber would create a second, less visible
staleness the very rule being added exists to prevent.

**Options considered:** (a) drop `.claude/*` and expose the whole directory, so `check-ignore`
is silent — but then local settings and cache become committable, against the plan's own
sentence; (b) keep `.claude/*` + negations and read the criterion by exit code; (c) ignore
`.claude/` and un-ignore both subdirectories individually, which hits the "cannot re-include
inside an excluded directory" rule and leaves rules/skills untracked again — the exact bug.

**Decision:** (b). Verified by exit code and behaviour: `git check-ignore -q` returns 1 for all
three paths, and 18 `.claude/` files plus 11 `docs/` files are addable. The Git Tracking Guard
was written against that meaning rather than against empty output.

**Basis:** 09 A9 precedence 3 (specific rule files over a plan's acceptance wording; here the
plan's own two requirements conflict, so the one that preserves the stated intent — tracked
rules/skills, ignored local junk — wins) with the RULE CONFLICT recorded.

**Impact:** `.gitignore` carries a clarifying comment so the next agent does not "fix" the
negations back into the untracked state. The report states the deviation. Fully reversible.

**Proposed AGENTS.md change:** none needed — this is a plan-wording defect. The §0 guard already
states the check as "MUST return no output **for them**", which is the exit-code meaning.

**Status:** OPEN — worth correcting in the plan template the next time one is written.

---

## D-2026-11-15-10 — 30 stale-skill hits reported, not fixed

**Step:** `core/04-agents-and-rules-upgrade`.
**Type:** GAP (scope boundary).

**Situation:** the A5b sweep this step added was run against this step's own edits and returned
30 hits across five skills: `delete-action-builder` (6), `edit-form-builder` (5), `form-builder`
(5), `index-action` (5), `store-action-builder` (7), plus 2 residual hits in
`update-action-builder`. They are the same defect `core/03` recorded as D-2026-11-15-08 — rule
files that do not exist, `Route::resource()` which WordPress has no equivalent of, and `DB::`
facade references — now itemised with line numbers.

**Options considered:** fix all 30 now, using the new A5b rule as authority; or report them.

**Decision:** **reported, not edited.** A5b authorises fixing hits *inside a step's write scope*;
this step's scope is `.gitignore`, `AGENTS.md` and rule `09`. The five skills are outside it,
and `core/03` already established — with the developer's explicit agreement — that they need a
brief naming them, not an unprompted edit.

**Basis:** §6 SCOPE; 09 A2.5 and A5b's own "outside it: do NOT edit".

**Impact:** five skills still instruct agents to use routing, rule files and a database facade
this project does not have. Third consecutive step to report the list; the value added here is
the line numbers. This is exactly the failure mode A5b was written to surface.

**Proposed AGENTS.md change:** none — the fix belongs in a follow-up brief naming the five skills.

**Status:** OPEN — needs a follow-up step.

---

## D-2026-11-15-11 — `delete-action-builder` cites a principle section that does not exist

**Step:** `core/04-agents-and-rules-upgrade`.
**Type:** RULE ERROR (in a skill).

**Situation:** `delete-action-builder/SKILL.md:5` cites `02-framework-adapter-laravel.txt` for
"the project's rich-domain principle" and the section it names has no counterpart in the real
`02-framework-adapter-wordpress.txt`. This is a distinct defect from the two `core/03` tabled
(citation to a nonexistent *file*, and Laravel-only *routing*): it is a citation to a nonexistent
*section* of an existing file, so a search-and-replace of the filename would leave the reference
still wrong.

**Options considered:** correct the citation now; or record it with the rest.

**Decision:** recorded, not corrected — `delete-action-builder` is outside this step's scope for
the same reason as D-2026-11-15-10, and correcting a citation requires reading rule `02` to find
which section the principle actually lives in, which is skill-rewrite work.

**Basis:** §6 SCOPE; 09 A2.5.

**Impact:** agents running that skill are pointed at a section that does not exist, so the
principle is effectively unread. One row in the next skill-cleanup brief.

**Proposed AGENTS.md change:** none.

**Status:** OPEN — folds into the follow-up brief with D-2026-11-15-10.

---

## D-2026-11-15-12 — the plan's prescribed routing API does not exist in this project

**Step:** `core/05-remaining-skills-cleanup`.
**Type:** RULE CONFLICT (plan instruction vs. verified codebase).

**Situation:** the plan orders `Route::resource()` replaced with "WordPress REST API routing
(`register_rest_route()`)". Two checks contradict it. `register_rest_route()` appears **zero times**
in `app/`, `routes/`, `core/` — it is called inside `framework/Routing/Adapters/RestApiRouterAdapter.php:119`
and `framework/Routing/Router.php:238/266`, i.e. it is an implementation detail the framework's
`Route::` facade wraps. And the actions in question (delete, store, update) are **web** routes in
`routes/web.php` that end in a redirect, not REST endpoints: `Route::post('companies/delete', ...)`
with `->withOptions(['action' => ...])` and `->middleware(['nonce:' . ...])`. A skill teaching
`register_rest_route()` would produce code no module in this project contains, and would misplace a
web form handler onto a REST route.

**Options considered:** (a) follow the plan literally and teach `register_rest_route()`;
(b) rewrite against the `Route::` facade as `routes/web.php` actually uses it; (c) teach both with a
note on when REST is right.

**Decision:** (b), after raising it with the developer, who chose "Route:: facade, per real code".
REST endpoints already exist for reads (`routes/api.php`, `LeadController`), so a future REST-route
skill has a real reference; this step's five skills are all web/admin screens.

**Basis:** 09 A9 precedence 1 (the developer's explicit instruction in the current brief) applied to
the plan's own conflict; §11 (adapters isolate framework detail) argues against teaching the raw
WordPress function in a delivery skill.

**Impact:** all five skills' routing sections rewritten against `routes/web.php` with a named live
cross-reference. Reversible; no code touched.

**Proposed AGENTS.md change:** none — the correction belongs in the plan template.

**Status:** OPEN — plan wording to fix if a similar brief is written.

---

## D-2026-11-15-13 — the plan's prescribed `$wpdb` helpers are not callable from a Service

**Step:** `core/05-remaining-skills-cleanup`.
**Type:** RULE CONFLICT (plan instruction vs. §9/§11 layering).

**Situation:** the plan orders Eloquent methods replaced with "our custom `$wpdb` helpers
(`findRecordForUpdate`, `write`, `insert`)". Those three exist — but as `protected` methods on
`BaseWriteRepository` (`core/Shared/Infrastructure/Repositories/BaseWriteRepository.php:247`, `:144`,
`:93`), which is **Infrastructure**. A Service that called them would be both a fatal visibility
error and a §9 boundary violation (a Command Service reaching past its port into the adapter's base
class). The live vocabulary is two-layered: the Service calls the **port**
(`CompanyRepositoryContract::delete(int $companyId): void`), and the adapter calls the helper
(`$this->deleteRecord($companyId, ...)`).

**Options considered:** (a) teach the helpers at every layer, as written; (b) teach the port in
Services and the helpers in adapters; (c) teach only the port, leaving helper mechanics to rule 03.

**Decision:** (b), after raising it with the developer, who chose "Service calls the port; adapter
uses the helpers". The skills' repository tasks now show both layers explicitly, which is also what
makes the CQRS split legible to an agent.

**Basis:** 09 A9 precedence 1 (developer's instruction in the brief, resolving the plan's conflict);
AGENTS.md §9 (port split) and §11 (ports and adapters).

**Impact:** every Service snippet uses the port; every adapter snippet extends
`BaseWriteRepository`/`BaseReadRepository` and uses the inherited helper. Also corrected
`delete(Entity): bool` → `delete(int): void` to match the live contract. Reversible.

**Proposed AGENTS.md change:** none.

**Status:** OPEN — plan wording to fix.

---

## D-2026-11-15-14 — the plan's step ID says `core/06`; disk says `core/05`

**Step:** `core/05-remaining-skills-cleanup`.
**Type:** GAP (numbering).

**Situation:** the plan's headings read `# STEP ID: core/06-remaining-skills-cleanup`, but no
`core/05` report or PROJECT-LOG row exists — the previous executed step was `core/04`. Taking `06`
would either skip a number or imply a `core/05` that was never run, breaking the PROJECT-LOG
sequence a fresh session resumes from (09 A14, "the filesystem is the truth").

**Options considered:** file as `core/06` to match the plan; file as `core/05` to match disk; ask.

**Decision:** filed as **`core/05`**, with the plan's `06` reported as a typo. A9 settles it without a
halt: the report layout is `<NN>-<step-slug>.md` and A11 requires "EXISTING FILES WIN / keep their
numbering", so continuing the existing 01→04 sequence is the recorded convention, and `06` would
leave a hole that reads as a lost step.

**Basis:** 09 A11 (report layout and numbering), A14 (disk is the truth), A9 Tier 2 (a gap the rules
settle).

**Impact:** the plan file keeps its `06`; the report, PROJECT-LOG row and this decision use `05`. If
the developer intended a real skipped step, the number is a one-line correction.

**Proposed AGENTS.md change:** none.

**Status:** OPEN — confirm the intended number.

---

## D-2026-11-15-15 — the acceptance grep cannot reach zero on a correct rewrite

**Step:** `core/05-remaining-skills-cleanup`.
**Type:** RULE CONFLICT (acceptance criterion vs. its own intent).

**Situation:** acceptance criterion 1 requires `grep -r "Route::resource" .claude/skills/` to return
**0 hits**. A skill that must stop an agent using `Route::resource()` has to name it: the checklist
line reads "No `Route::resource()`, and no direct `register_rest_route()` call". Six such lines exist
(one per skill, including the out-of-scope `update-action-builder`). Satisfying the criterion
literally would mean deleting the prohibitions — leaving five skills that no longer *instruct* the
wrong API but also no longer *warn* against it, which is weaker, not cleaner. Criterion 2
(`02-framework-adapter-laravel.txt` → 0 hits) is met literally and unambiguously.

**Options considered:** (a) delete the prohibition text to reach zero hits; (b) keep the prohibitions
and satisfy the criterion by intent; (c) keep one prohibition in a shared location and reference it.

**Decision:** (b). Verified mechanically rather than by eye: a script matched every `Route::resource`
occurrence against a negation word on the same line — **0 genuine instructions remain**. The criterion
is reported as met by intent, with the method of verification stated in the report so the claim is
checkable.

**Basis:** 09 A9 precedence 3 (the specific rule — §6 SCOPE and the anti-hallucination checklist
convention that a prohibitive item names its subject — over a plan's acceptance wording); 09 A2.3
(verify, don't assume) governs how the claim is evidenced.

**Impact:** none on the codebase; the report states the reinterpretation explicitly as Deviation 2.

**Proposed AGENTS.md change:** none — but a future acceptance criterion of this kind should read
"zero hits that *instruct* X", not "zero hits for X".

**Status:** OPEN.

---

## D-2026-11-15-16 — the pipeline needs a Scope Gate before Mapping

**Step:** `core/06-log-watcher-skill-enhanced`.
**Type:** GAP (the plan's pipeline omits a step it depends on).

**Situation:** the plan mandates a 4-step sequence, Log -> Mapping -> Source Inspection -> Confirm
Violation, and its own guiding principle says a mapping is a lead, not a verdict. Neither the
sequence nor the matrix contains any check on *whose code* failed. Running the pipeline against the
live `wp-content/debug.log` shows why that matters: of 6 Fatal blocks and 4 distinct messages, the
owners are a **deleted temp probe** (`.probe-del2.php`), a **third-party plugin**
(`wedevs-academy/vendor/autoload.php`), **WordPress core** (`wp-admin/includes/plugin.php`), and a
**PHP platform check** (`vendor/composer/platform_check.php`). Frame census: 7 WordPress core,
4 our `tests/manual/probe-*.php`, 2 our `vendor/`, 4 outside, and only 4 in scope
(`app/` 2, `framework/` 2 — the same single fault). Applying Mapping to the out-of-scope entries
would attribute a third-party plugin's missing dependency to `02` §5 (our DI bindings).

**Options considered:** (a) the plan's exact 4 steps, mapping every entry; (b) insert a Scope Gate
between Log Analysis and Mapping, and report non-owned frames as OUT OF SCOPE with their owning
path; (c) add the ownership note as advisory guidance inside Mapping.

**Decision:** (b), after raising it with the developer, who chose the gate. It is a hard step, not a
note: an entry whose trace never reaches `app/`, `core/`, `framework/` or `routes/` cannot be a
breach of this project's rules, and the skill says so plainly.

**Basis:** 09 A9 precedence 1 (the developer's explicit instruction in the current brief) resolving
a gap the plan does not cover. The plan's own guiding principle supports it — the matrix identifies
*where to investigate*, which is meaningless for code our rules do not govern.

**Impact:** the skill's pipeline is 5 steps; the report states this as Deviation 1. It also gives
the log's stale-frame case a home (a frame pointing at deleted code is classified, not mapped).

**Proposed AGENTS.md change:** none beyond the §15 added by this step, which already encodes the
gate.

**Status:** OPEN — the plan's STEP numbering (4 steps) and the skill (5) now differ by design.

---

## D-2026-11-15-17 — the plan's log path is cwd-dependent

**Step:** `core/06-log-watcher-skill-enhanced`.
**Type:** RULE ERROR (in the plan's command).

**Situation:** the plan gives `grep -n -C 5 "Fatal error" wp-content/debug.log`. That path is
correct from the WordPress root (`wp-lead-bridge/`) but wrong from this project's working directory,
the plugin root (`wp-content/plugins/wp-mini-laravel/`), where the real path is `../../debug.log`.
Verified: `wp-content/debug.log` exists from the WP root; there is **no** `debug.log` inside the
plugin directory. The failure mode is silent — a wrong path returns empty output, which reads
exactly like "the log is clean", producing a false negative that looks like a finding of no errors.

**Options considered:** (a) the plan's single path; (b) teach both paths with the cwd each assumes;
(c) resolve the path into a variable and require the cwd to be stated.

**Decision:** (b), after raising it with the developer, who chose both paths. The skill opens with
Step 0, a table of cwd -> path, and requires confirming the path resolves to a real file
(`ls -la`) before any conclusion.

**Basis:** 09 A9 precedence 1 (the developer's instruction in the brief); 09 A2.3 (verify, don't
assume) and A6 C1 (files planned exist) both argue for the check.

**Impact:** the skill has a Step 0 the plan does not describe; the report states it as Deviation 2.
The `AGENTS.md` §15 bullet records the same cwd rule.

**Proposed AGENTS.md change:** none.

**Status:** OPEN — plan command to correct if reused.

---

## D-2026-11-15-18 — the matrix's `mysqli_sql_exception` row does not match this log

**Step:** `core/06-log-watcher-skill-enhanced`.
**Type:** AMBIGUOUS BRIEF / RULE ERROR (matrix row vs. observed evidence).

**Situation:** the plan's matrix makes `mysqli_sql_exception` and SQL syntax errors a **High**
confidence pointer to `02` §7 (Persistence). The live log contains exactly one `mysqli` entry and it
is a **`PHP Warning`** — `mysqli_real_connect(): (HY000/2002): No connection could be made` — a
connection failure, not the row's exception class. Separately, `02` §7.6 requires adapters to
convert `$wpdb` failures into `\RuntimeException` without SQL in the message, which suggests a
`mysqli_sql_exception` should rarely if ever reach the log in this project at all.

**Options considered:** (a) rewrite the row to target `\RuntimeException` and connection fatals;
(b) keep the row as the plan wrote it and record the mismatch; (c) keep the row and add both
exception classes.

**Decision:** (b) — the row is kept verbatim as the plan specifies, and the mismatch is recorded
here and in the report. Renaming a matrix row the plan fixes by name is a scope expansion on a
stronger basis than I have; the developer can decide with this evidence in hand. The skill does not
overclaim: the row's rationale already says "direct `$wpdb`/query mismatch", and Mapping is
explicitly a lead, not a verdict.

**Basis:** §6 SCOPE (change nothing outside the prompt) and 09 A2.2 (a minor ambiguity is recorded,
not halted on).

**Impact:** the first matrix row may be aimed at an exception class this project's `02` §7.6 forbids
from escaping the adapter. A future revision should either add `\RuntimeException` from an adapter,
or point SQL failures at the connection-level fatal instead.

**Proposed AGENTS.md change:** none — the fix belongs in the skill's matrix, on the developer's
instruction.

**Status:** OPEN — needs the developer's call on the row's target.

---

## D-2026-11-15-19 — "any output" is an over-broad halt condition for the tracking guard

**Step:** `core/07-autonomous-fix-loop`.
**Type:** RULE CONFLICT (plan instruction vs. the mechanics of the command it names).

**Situation:** the plan requires `git check-ignore -v .claude/rules .claude/skills docs/ai-reports` to
be run and says: "If this command returns ANY output, HALT immediately." That is not a safe reading
of the command. `git check-ignore -v` prints the deciding pattern for a path *and still exits 0* for
an ignored path — but it also prints a line for a **negation** rule (`!.claude/rules/`) when the path
is in fact **tracked**. This project's `.gitignore` uses exactly that shape, established in `core/04`
to keep `.claude/rules/` and `.claude/skills/` tracked while ignoring local junk (D-2026-11-15-09).
So the plan's literal condition would halt on a healthy repository: the tracked case is the one that
prints.

**Options considered:** (a) apply the literal condition and halt; (b) drop the negations to silence
the command, which un-tracks the rules and skills again — the original bug; (c) run the plan's
command verbatim and judge the outcome by exit code, which is what the command actually reports.

**Decision:** (c). The command was run **verbatim** as the plan specifies, returned no output with
exit 1, and the step proceeded. The plan's halt condition is restated for future steps as: a **path
is ignored** iff `git check-ignore -q <path>` exits 0; printed lines alone are not a halt.

**Basis:** 09 A9 precedence 3 (a specific rule file over a plan's acceptance wording where the two
conflict) plus the RULE CONFLICT record required by A9; the same defect was already recorded once as
D-2026-11-15-09, so this is its second occurrence in a plan.

**Impact:** no file changed for this decision; the gate is documented in the report with the command
output and its exit code so the reading is checkable. Reversible.

**Proposed AGENTS.md change:** none — §0 already states the guard check correctly. The fix belongs in
the plan template, which has now produced this defect twice.

**Status:** OPEN — second occurrence; worth correcting the template before the next plan.

---

## D-2026-11-15-21 — the local pre-commit hook validates staged blobs

**Step:** `core/09-pre-commit-hooks`.
**Type:** GAP.

**Situation:** the plan's lint example runs `php -l "$file"` against the working-tree path. A commit hook should validate what is actually staged; a file can differ between the index and the worktree, and filenames can contain spaces or newlines.

**Options considered:** (a) run tools against working-tree paths as shown; (b) read each staged blob from the Git index and pipe it to the checker; (c) block commits whenever index and worktree differ.

**Decision:** (b). Enumerate paths NUL-delimited, then feed `git show :<path>` into PHP lint and the debug scan. Exclude deleted entries and skip binary blobs for text scanning. Keep the hook local at `.git/hooks/pre-commit`, as requested, without changing `core.hooksPath` or adding an installer.

**Basis:** 09 A9 tier 2 (no rule covers staged-vs-working-tree validation); judgment: inspecting the committed snapshot is the smallest correct pre-commit check and preserves support for unusual filenames.

**Impact:** `.git/hooks/pre-commit` and this step's report/log. The hook is checkout-local and is not distributed through Git.

**Proposed AGENTS.md change:** none.

**Status:** OPEN — a repository-managed installation mechanism is a separate scope decision.

---

## D-2026-11-15-20 — persona mandates are bounded by project rules and hard stops

**Step:** `core/08-specialized-agent-personas`.
**Type:** RULE CONFLICT (plan instructions vs. binding architecture and hard-stop rules).

**Situation:** the plan says Domain changes may be handled by "Command Handlers", grants the Security Auditor "absolute veto power" over other concerns, and describes exception wrapping generically. This project defines Command/Query Services (AGENTS.md §8), makes security vetoes subordinate to hard stops (AGENTS.md §6 and rule 09 A10), and names the `$wpdb` duplicate translator specifically (rule 02 §7). Literal persona text could therefore teach a nonexistent service shape, authorize bypassing a hard stop, or conflict with the adapter's real exception boundary.

**Options considered:** (a) copy the brief literally; (b) implement persona guidance constrained by the existing project rules; (c) omit persona-specific conflict and veto guidance.

**Decision:** (b). Domain guidance references Entity behavior and the existing Command/Query Service pattern, not Command Handlers. The Security Auditor may veto only a concrete, evidence-backed vulnerability; its veto blocks unsafe completion but cannot override scope, forbidden-action, or other A10 hard stops. DB guidance uses the established `$wpdb` preparation, transaction, and adapter exception-translation rules. The plan's requested security/correctness/purity/performance ordering and core principle are retained.

**Basis:** AGENTS.md §§6, 8, 10–11; rules 02 §7, 05 R1/R4, and 09 A10; A9 precedence 2 over the plan's unqualified wording.

**Impact:** `.claude/rules/12-persona-domain-specialist.md`, `.claude/rules/13-persona-db-optimizer.md`, `.claude/rules/14-persona-security-auditor.md`, `AGENTS.md`, and this report/log. Reversible documentation changes; plan remains read-only.

**Proposed AGENTS.md change:** none — A17 states the project-bounded handover, conflict, and veto protocol.

**Status:** OPEN — developer review of the A17 wording is welcome.
