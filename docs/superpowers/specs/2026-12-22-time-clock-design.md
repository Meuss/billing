# Time clock and sidebar: design

Status: approved by Thomas on 2026-12-22.

## Why

Log time while working instead of reconstructing it, without forgetting a running clock. Tasks are used 90% of the time, so they sit near the top of the sidebar.

## Approaches

- **Clock stored on the server, reviewed on Stop (chosen).** Survives reloads, closed tabs and another computer.
- **Browser-only clock.** Less to build, but easily lost.
- **Log automatically on Stop.** Fewer clicks, but no review or description.

## Clock

- Started from the Task page or a Task row. One at a time, enforced by a unique column.
- Not on billed or cancelled Tasks. A Task cannot become billed or cancelled while its clock runs.
- A bar on every page shows the Task, elapsed time, Stop and Discard.
- Stop opens the usual Time Entry form, prefilled. Saving creates the entry and ends the clock in one transaction. Closing the form leaves it running. Discard ends it with no entry.
- Existing rounding: start floored to 5 minutes, elapsed time rounded up to 15.
- The browser tab shows `● 0:42 Task` and a dotted icon.
- A soft chime at every 15 minutes elapsed, from one tab only. It needs an open tab, and browsers may mute it until the page has been clicked. Before chiming, the tab checks that the clock still runs.

## Sidebar

Dashboard, then Tasks (a plain entry: an orange button was tried and dropped), then Work (Clients, Projects), Billing (Expenses, Invoices), Proposals (Estimates, Contracts), Settings (Billing, Documents).
