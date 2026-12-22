# Estimates and Contracts Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Create short, branded Estimate and Contract PDFs from a pre-filled form, with reminders for forgotten work and costs.

**Architecture:** Two Eloquent models with JSON columns for their sections, costs, checklist and clauses. Totals, warnings, numbering and lifecycle live in `app/Domain/Documents/`; Filament stays thin. PDFs share the Invoice's dompdf setup, styles and header through an extracted renderer and Blade partials.

**Tech Stack:** Laravel 13, Filament 5, Pest 5, MySQL 8, dompdf 3.1, spatie/laravel-settings. No new dependencies.

**Spec:** `docs/superpowers/specs/2026-12-22-estimates-contracts-design.md`

## Global Constraints

- **Never commit.** Thomas commits himself. Leave all changes uncommitted; subagents too.
- Money is integer centimes, calculated with `App\Domain\Invoicing\Money`. No floats.
- Totals: one-off and yearly are never added together; each is rounded with `Money::toNearestFiveCents()`.
- Numbers: `E-YYYY-NNN` and `C-YYYY-NNN`, each starting at 001 every year. Invoice numbering is untouched.
- Admin UI in English; PDF text in the document's language (`fr` or `en`).
- PDFs use table layout only (ADR 0001). Orange `#ff6a13` appears only in the logo and under the main total.
- Lifecycle methods run in one transaction, lock the row and throw `DomainException`, as in `InvoiceService`.
- Invoice PDF output and existing Invoice tests must not change.
- Full suite: `php artisan test --parallel --processes=6` (one database per process). Never start two separate test commands at once: both would reset `billing_testing`.
- Run `vendor/bin/pint --dirty` at the end of each task.

## Data shapes

```php
// sections: hours is a decimal string; an unpriced value is null
['title' => string, 'bullets' => string /* one per line */, 'pricing' => 'hours'|'fixed',
 'hours' => ?string, 'rate_cents' => ?int, 'amount_cents' => ?int]
// costs
['description' => string, 'amount_cents' => int, 'frequency' => 'one_off'|'yearly']
// checklist
['label' => string, 'state' => 'undecided'|'covered'|'not_included'|'not_relevant']
// clauses
['title' => string, 'body' => ?string]
```

## Review Focus

1. Unpriced sections: counted as zero, warned about, and shown as "—" in the PDF, never "CHF 0.00". (Tasks 3, 4)
2. A long document: sections, clauses and signatures flow over several pages without losing text; the signature block is not split. (Task 7)
3. Settings changed after a document is created: its sections, checklist and clauses stay as they were. (Tasks 3, 6)
4. Unsaved form edits when "Mark as sent" is clicked: they are saved and included in the PDF. (Tasks 5, 7)
5. Blank bullet lines and text containing HTML: blanks are skipped and HTML is printed as text. (Task 4)

---

### Task 1: Shared PDF renderer

**Files:**
- Create: `app/Support/PdfRenderer.php`, `resources/views/pdf/partials/{styles,header,footer}.blade.php`
- Modify: `app/Domain/Invoicing/InvoicePdf.php`, `resources/views/pdf/invoice.blade.php`
- Test: existing `tests/Feature/InvoicePdfTest.php`

**Interfaces:**
- Produces: `PdfRenderer::render(string $view, array $data): string`. It adds `logo`, `fonts`, `sender` and `iban` to the data. `InvoicePdf::formatIban()` stays where it is.
- Partials: `styles` (fonts, page, shared classes), `header` (logo and sender), `footer` (footer text; IBAN only when `$showIban` is true).

- [ ] **Step 1:** Before changing anything, render the `pdfSampleInvoice()` HTML for FR and EN, draft and sent, to the scratchpad using a temporary test.
- [ ] **Step 2:** Move the dompdf setup into `PdfRenderer` and the shared Blade into the partials. Invoice-only styles stay in `invoice.blade.php`.
- [ ] **Step 3:** Render the same HTML again and compare it, ignoring whitespace. Expected: no differences. Delete the temporary test.
- [ ] **Step 4:** Run `php artisan test tests/Feature/InvoicePdfTest.php`. Expected: PASS.

### Task 2: Document settings

**Files:**
- Create: `app/Settings/DocumentSettings.php`, `database/settings/2026_12_22_000000_create_document_settings.php`, `app/Filament/Pages/ManageDocumentSettings.php`
- Modify: `config/settings.php` (register the class)
- Test: `tests/Feature/DocumentSettingsTest.php`

**Interfaces:**
- Produces: group `documents` with `array $default_sections` and `array $default_checklist` (`[['fr' => string, 'en' => string]]`), and `array $default_clauses` (`[['title_fr', 'title_en', 'body_fr', 'body_en']]`, bodies `''`).
- Produces: `sectionsFor(Language $l): list<string>`, `checklistFor(Language $l): list<string>`, `clausesFor(Language $l): list<array{title: string, body: string}>`.

Seeded copy (EN / FR):

- **Sections:** Design / Design; Development / Développement; Testing and launch / Tests et mise en ligne; Project management / Gestion de projet.
- **Checklist:** Hosting / Hébergement; Domain name / Nom de domaine; Email / E-mail; Paid licences and services / Licences et services payants; Content and copywriting / Contenu et rédaction; Images / Images; Translations / Traductions; Content migration / Migration du contenu; Testing / Tests; Browser and mobile checks / Vérifications navigateurs et mobiles; Accessibility / Accessibilité; SEO / Référencement (SEO); Analytics / Statistiques de visite; Privacy and cookies / Protection des données et cookies; Training / Formation; Project management and meetings / Gestion de projet et séances; Revision rounds / Cycles de corrections; Launch / Mise en ligne; Maintenance and support / Maintenance et support; Backups and security updates / Sauvegardes et mises à jour de sécurité.
- **Clauses:** Payment / Paiement; Changes to scope / Modifications du périmètre; Client responsibilities / Responsabilités du client; Ownership / Propriété; Confidentiality / Confidentialité; Liability / Responsabilité; Termination / Résiliation; Governing law / Droit applicable.

- [ ] **Step 1:** Write failing tests: `defaults are seeded` (4 sections, 20 checklist items, 8 clauses, every body `''`; `checklistFor(Language::Fr)[0]` is `Hébergement`), `page requires MFA`, `page saves an edited, added and removed item`, `both languages are required for names`.
- [ ] **Step 2:** Run `php artisan test tests/Feature/DocumentSettingsTest.php`. Expected: FAIL, class not found.
- [ ] **Step 3:** Implement. The page is at slug `document-settings`, in the `Settings` group, with one reorderable repeater per list. Help text on clauses: "Use your own wording. Clauses without text are left out of the PDF."
- [ ] **Step 4:** Run the tests again. Expected: PASS.

### Task 3: Estimate rules

**Files:**
- Create: `app/Enums/{EstimateStatus,ChecklistState,CostFrequency,SectionPricing}.php`, `app/Models/Estimate.php`, `database/factories/EstimateFactory.php`, `database/migrations/2026_12_22_100000_create_estimates_table.php`, `app/Domain/Documents/{DocumentTotals,DocumentNumberGenerator,EstimateWarnings,EstimateService}.php`
- Modify: `app/Models/Client.php` (`estimates()`, `canBeDeleted()`, exception text)
- Test: `tests/Unit/DocumentTotalsTest.php`, `tests/Feature/EstimateServiceTest.php`

**Interfaces:**
- Table: `client_id` (restrict), `number` (nullable, unique), `title`, `language`, `summary` (nullable text), `sections`/`costs`/`checklist` (JSON), `show_hours` (default true), `status` (default draft), `valid_until`, `sent_on`, `decided_on` (nullable dates), `pdf_path` (nullable), timestamps.
- `EstimateStatus`: `Draft`, `Sent`, `Accepted`, `Declined`, with `label()` and `color()` like `InvoiceStatus`.
- `DocumentTotals::for(array $sections, array $costs): self` with readonly `int $oneOffCents`, `int $yearlyCents`; `DocumentTotals::sectionCents(array $section): ?int` (null when unpriced).
- `DocumentNumberGenerator::next(string $model, string $prefix, int $year): string`, locking like `InvoiceNumberGenerator`.
- `EstimateWarnings::for(array $sections, array $checklist): list<string>`, e.g. `Not decided: Domain name`, `No price: Design`.
- `EstimateService`: `createDraft(Client, string $title, Language): Estimate`, `update(Estimate, array): void`, `markSent(Estimate, CarbonImmutable): void`, `accept(Estimate, CarbonImmutable): void`, `decline(Estimate, CarbonImmutable): void`, `duplicate(Estimate): Estimate`, `deleteDraft(Estimate): void`.

- [ ] **Step 1:** Write failing totals tests: 12 h × 12000 is 144000; 1.5 h × 12000 is 18000; a fixed amount is used as is; an unpriced section returns null and counts as 0; one-off costs join Work while yearly costs do not; 10002 rounds to 10000 and 10003 to 10005.
- [ ] **Step 2:** Write failing service tests:
  - a new draft has the four sections in its language, priced by hours with null hours and the Default Rate, and 20 undecided items;
  - changing Settings afterwards leaves it unchanged;
  - first number is `E-2026-001`, the next `E-2026-002`, and 2027 starts at `E-2027-001`;
  - `valid_until` becomes `sent_on` + 30 days when empty and is kept when set;
  - sending is refused with a future date, no sections, a validity date before the sent date, or a negative total;
  - sending with undecided items works;
  - accept and decline need a sent Estimate and a date from the sent date to today;
  - a sent Estimate refuses content changes and deletion, including directly on the model;
  - duplicate gives a draft with the same content and no number, dates or PDF, and undecided items keep their state;
  - a Client with an Estimate cannot be deleted.
- [ ] **Step 3:** Run both files in one command. Expected: FAIL.
- [ ] **Step 4:** Implement. Freeze fields in the model's `updating` hook, as `Invoice::LOCKED_WHEN_ISSUED` does.
- [ ] **Step 5:** Run both files, plus `ClientProjectTest.php`. Expected: PASS.

### Task 4: Estimate PDF

**Files:**
- Create: `app/Domain/Documents/EstimatePdf.php`, `app/Http/Controllers/EstimatePdfController.php`, `resources/views/pdf/estimate.blade.php`, `resources/views/pdf/partials/scope.blade.php`, `lang/{en,fr}/document.php`
- Modify: `EstimateService::markSent()` (store the PDF in the transaction), `routes/web.php`
- Test: `tests/Feature/EstimatePdfTest.php`

**Interfaces:**
- `EstimatePdf::render(Estimate, bool $draft): string`, `store(Estimate): string` (path `estimates/{number}.pdf`), `filename(Estimate): string`.
- Route `estimates.pdf` at `estimates/{estimate}/pdf`, inside the existing protected group.
- `scope.blade.php` prints Work, Costs, totals and "Not included" from `$sections`, `$costs`, `$checklist`, `$showHours`, `$totals`. Contracts reuse it.

FR / EN labels: Devis / Estimate; Prestations / Work; Coûts / Costs; Unique / One-off; Par an / Yearly; Total unique / One-off total; Total par an / Yearly total; Non compris / Not included; Valable jusqu'au / Valid until; Heures / Hours.

- [ ] **Step 1:** Write failing tests, reading text as `InvoicePdfTest` does (move `pdfText()` to `tests/Pest.php`): both languages show their labels; separate totals appear; `show_hours` off hides hours and rates but keeps prices; only "not included" items are printed, and the heading disappears when there are none; the yearly total disappears without yearly costs; unpriced shows "—" and not `chf 0.00`; blank bullets are skipped; `<b>x</b>` prints literally; drafts have the watermark; the sent PDF is stored and unchanged after Settings change; guests are redirected.
- [ ] **Step 2:** Run `php artisan test tests/Feature/EstimatePdfTest.php`. Expected: FAIL.
- [ ] **Step 3:** Implement, following the Invoice layout. The one-off total is the main total, with the orange line.
- [ ] **Step 4:** Run it again with `InvoicePdfTest.php`. Expected: PASS.

### Task 5: Estimate screens

**Files:**
- Create: `app/Filament/Resources/Estimates/` with `EstimateResource`, `EstimateActions`, `Pages/{List,Create,Edit,View}Estimate(s)`, `Schemas/{EstimateForm,EstimateInfolist}`, `Tables/EstimatesTable`
- Test: `tests/Feature/EstimateUiTest.php`

**Interfaces:**
- Consumes: `EstimateService`, `EstimateWarnings`, `DocumentTotals`, route `estimates.pdf`.
- `EstimateForm::toForm(array $data): array` and `fromForm(array $data): array` convert centimes to and from CHF text inside sections and costs.

- [ ] **Step 1:** Write failing tests: create takes an active Client, title and language (filled from the Client, and fixed after creation) and opens the edit page; editing saves CHF 120.00 as 12000; bad hours or amounts show errors; hours cannot be negative, fixed amounts can; live totals and warnings follow the form; "Mark as sent" saves unsaved edits first and lists the warnings without blocking; actions appear only in their statuses; Duplicate opens the new draft; a sent Estimate cannot be edited.
- [ ] **Step 2:** Run `php artisan test tests/Feature/EstimateUiTest.php`. Expected: FAIL.
- [ ] **Step 3:** Implement, following the Invoice resource. Order: details, Work, Costs, Checklist, then totals and warnings. Sections and costs are reorderable repeaters. The checklist is a compact fixed-order repeater with toggle buttons, and items can be added or removed. New sections use the Default Rate.
- [ ] **Step 4:** Set `navigationSort` to 6. Table columns: number, Client, title, status, sent date, one-off total, yearly total. 25 rows per page.
- [ ] **Step 5:** Run the tests again. Expected: PASS.

### Task 6: Contract rules

**Files:**
- Create: `app/Enums/ContractStatus.php`, `app/Models/Contract.php`, `database/factories/ContractFactory.php`, `database/migrations/2026_12_22_110000_create_contracts_table.php`, `app/Domain/Documents/{ContractService,ContractWarnings}.php`
- Modify: `app/Models/Estimate.php` (`contract(): HasOne`), `app/Models/Client.php`
- Test: `tests/Feature/ContractServiceTest.php`

**Interfaces:**
- Table: `estimate_id` (unique, restrict), `client_id` (restrict), the Estimate's content columns, `clauses` (JSON), `starts_on`, `delivers_on`, `sent_on`, `signed_on`, `cancelled_on` (nullable dates), `number`, `status`, `pdf_path`, timestamps.
- `ContractStatus`: `Draft`, `Sent`, `Signed`, `Cancelled`.
- `ContractService`: `createFromEstimate(Estimate): Contract`, `update(Contract, array): void` (accepts only `starts_on`, `delivers_on`, `clauses`), `markSent`, `markSigned`, `cancel` (each `(Contract, CarbonImmutable): void`), `deleteDraft(Contract): void`.
- `ContractWarnings::for(array $clauses): list<string>`, e.g. `No text: Payment`.

- [ ] **Step 1:** Write failing tests: only an accepted Estimate can create one, and only once; content is copied exactly and clauses come from Settings in its language; later Settings changes have no effect; the copied scope cannot be changed even in a draft; delivery before start is refused; numbers start at `C-2026-001` and do not affect `E-` numbers; empty clauses do not block sending; signing needs a sent Contract; a sent Contract can be cancelled but a signed one cannot; sent Contracts are frozen; deleting a draft lets the Estimate create another; a cancelled Contract still blocks a second one; a Client with a Contract cannot be deleted.
- [ ] **Step 2:** Run `php artisan test tests/Feature/ContractServiceTest.php`. Expected: FAIL.
- [ ] **Step 3:** Implement, then run it again with `EstimateServiceTest.php`. Expected: PASS.

### Task 7: Contract PDF and screens

**Files:**
- Create: `app/Domain/Documents/ContractPdf.php`, `app/Http/Controllers/ContractPdfController.php`, `resources/views/pdf/contract.blade.php`, `app/Filament/Resources/Contracts/` (same structure as Estimates, without a create page)
- Modify: `ContractService::markSent()` (store the PDF), `EstimateActions` (`createContract`, or "View contract" once it exists), `routes/web.php`, `lang/{en,fr}/document.php`
- Test: `tests/Feature/{ContractPdfTest,ContractUiTest}.php`

**Interfaces:**
- `ContractPdf` has the same three methods as `EstimatePdf`; path `contracts/{number}.pdf`; route `contracts.pdf`.

FR / EN labels: Contrat / Contract; Entre / Between; et / and; Début / Start; Livraison / Delivery; Conditions / Terms; Lieu et date / Place and date; Signature / Signature.

- [ ] **Step 1:** Write failing PDF tests: spec order in both languages; both parties named; clauses without text left out, and the Terms heading too when all are empty; absent dates left out; eight long clauses produce several pages with the last clause and both signature lines present; watermark, stored file and guest redirect as for Estimates.
- [ ] **Step 2:** Write failing screen tests: "Create contract" appears only on an accepted Estimate and opens the Contract's edit page; scope is shown read-only; dates and clauses save; "Mark as sent" saves first and lists empty clauses; actions appear only in their statuses.
- [ ] **Step 3:** Run both files in one command. Expected: FAIL.
- [ ] **Step 4:** Implement. Keep the signature block together with `page-break-inside: avoid`. Set `navigationSort` to 7.
- [ ] **Step 5:** Run both files with `EstimateUiTest.php`. Expected: PASS.

### Task 8: Vocabulary and final check

**Files:**
- Modify: `GLOSSARY.md` (Estimate, Contract, Checklist, Clause), `README.md` (feature line; stored PDFs under "Never touched by a deploy")

- [ ] **Step 1:** Update both files using the spec's definitions.
- [ ] **Step 2:** Render FR and EN sample PDFs for both documents to the scratchpad, plus a long contract. Open them and check spacing, page breaks, accents and orange use against an Invoice PDF.
- [ ] **Step 3:** Run `npm run build` and `vendor/bin/pint --test` together, then the full suite. Expected: all pass, including every Invoice test.
- [ ] **Step 4:** Report what changed and leave it uncommitted.
