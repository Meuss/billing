# Estimates and contracts: design

Status: approved by Thomas on 2026-12-22.

## Why

Produce short, branded Estimate and Contract PDFs quickly, without forgetting work or costs such as hosting.

- **Goals:** a pre-filled form, sections with bullets, automatic totals, reminders, and a Contract created from its Estimate in one click.
- **Non-goals:** online signing, emailing, creating Tasks from an Estimate, versions, discounts, VAT, standalone Contracts.
- **Failure would be:** long, detailed documents; a form slower than writing by hand; invented legal wording; changes to how Invoices behave.

## Approaches

- **A. Guided form (chosen by Thomas).** Calculates totals, shows undecided reminders and copies into a Contract. Fixed structure, most to build.
- **B. Free text from a template.** Quick and flexible, but no totals, and reminders are easy to skip.
- **C. A special kind of Invoice.** Reuses code, but mixes Estimates with Tasks, numbering and payments.

Also chosen by Thomas: the Contract follows the Estimate.

## Estimate

- **Header:** Client, title, language (defaults to the Client's), summary, valid until (defaults to 30 days after the Sent Date).
- **Work:** ordered sections, each with a title, bullets, and a price: either hours × rate (starts at the Default Rate) or a fixed amount. A new Estimate starts with Design, Development, Testing and Launch, and Project management, all unpriced.
- **Costs:** description, amount, and one-off or yearly.
- **Totals:** one-off (Work + one-off Costs) and yearly, never added together. Each is rounded to CHF 0.05, as on Invoices.
- **Show hours:** on by default. When off, the PDF shows prices only.
- **Status:** draft → sent → accepted or declined. Only drafts can be edited or deleted. Duplicate creates a new draft.

## Checklist

- Each item is **undecided**, **covered**, **not included** or **not relevant**. New Estimates start with every item undecided.
- "Covered" means it is already in Work or Costs. The app does not check this or add a price.
- "Not included" items are printed under "Not included". No other state is printed.
- Undecided items and unpriced sections appear as a warning on the form and before marking as sent. They never block.
- Starting list: hosting, domain, email, paid licences and services, content and copywriting, images, translations, content migration, testing, browser and mobile checks, accessibility, SEO, analytics, privacy and cookies, training, project management and meetings, revision rounds, launch, maintenance and support, backups and security updates.

## Contract

- "Create contract" appears on an accepted Estimate. One Contract per Estimate.
- It copies the Client, title, language, summary, Work, Costs, totals and "Not included" list. These are read-only: the agreed scope stays the same as the Estimate.
- Editable while a draft: start date, delivery date (both optional) and clauses.
- Clauses are copied from Settings in the Contract's language. Starting headings, with no text: payment, changes to scope, client responsibilities, ownership, confidentiality, liability, termination, governing law.
- Clauses without text trigger a warning and are left out of the PDF.
- The PDF ends with a place, date and signature block for both parties.
- **Status:** draft → sent → signed or cancelled. A draft can be deleted, after which the Estimate can create another.

## PDF

- Same look as Invoices: logo, sender and client blocks, fonts, thin lines, orange only in the logo and under the main total.
- Estimate order: summary, Work, Costs, totals, not included, validity date.
- Contract order: parties, summary, Work, Costs, totals, not included, dates, clauses, signatures.
- Drafts carry the existing watermark. Marking as sent assigns a number, freezes the document and stores the PDF, which is always served from storage afterwards.
- Numbers: `E-YYYY-NNN` and `C-YYYY-NNN`, each starting at 001 every year. Invoice numbering is untouched.

## Settings

A new "Document settings" page holds the default sections, checklist and clauses, each in French and English. Edits affect new documents only.

## How it is built

- Two new tables, `estimates` and `contracts`. Sections, costs, checklist and clauses are JSON columns, edited with Filament repeaters: they are only ever read with their document.
- Money is stored in centimes and calculated with the existing `Money` class.
- Lifecycle rules live in service classes, as with `InvoiceService`. PDFs use dompdf (ADR 0001).
- Shared PDF setup, styles and header are extracted from the Invoice PDF. Its output must not change.
- PDF routes use the same login and 2FA protection as Invoices.
- A Client with Estimates or Contracts can only be archived, not deleted.
- `GLOSSARY.md` gains Estimate, Contract, Checklist and Clause.

## Tests

Totals and rounding, numbering, status rules, frozen documents, contract copying, warnings, both languages' PDF text, private PDF routes, client deletion, and the existing Invoice tests unchanged.

## Left to the builder

Exact form layout, icons, spacing and page-break handling.
