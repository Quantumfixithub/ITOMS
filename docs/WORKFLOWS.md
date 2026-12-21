# Workflow automation (Phase 15)
Open Administration, Workflows. Needs `workflows.view` (read) or `workflows.manage` (change). Super Admin and IT Manager can manage; Auditor can read.

## Parts
- **Trigger**: ticket created; ticket changes status; ticket past its target; ticket within N hours of its target; asset warranty ends within N days; asset maintenance due within N days; hourly, daily or weekly schedule.
- **Conditions** (up to 4, all must be true): priority, status, category id, subject contains, assignee none/any, requester department, asset name. Fields that do not fit the trigger are refused.
- **Actions** (up to 5, in order): notify everyone with a chosen permission (fixed list of 7), notify the assignee, notify the requester, set priority, assign to the technician with the fewest open tickets, add an internal note, send an operations summary. Messages can use {reference} {subject} {priority} {status} {asset} {date}.
- Click "Add starter workflows" for eight examples. They are created switched off.

## When things run
Ticket events run immediately. Scan and schedule workflows run when someone is signed in, at most every 15 minutes. With a real cron, call the address shown on the Workflows page (it contains a secret key) every 15 minutes. InfinityFree has no cron, so there the schedule depends on people using the system.

## Safety rules built in
- A workflow can never start another workflow.
- Each workflow runs once per record and event (unique key), so there are no duplicate notifications. Status-change workflows run once per ticket and status.
- At most 200 runs per workflow per hour.
- A failing workflow is logged and never blocks the ticket or page that caused it.
- Failed runs show on the run history and can be retried 3 times in total.
- Internal notes are always internal. Run history is kept 90 days. Every create, change, enable, disable and delete is in the audit log.

## Known limits
Conditions cannot be combined with OR. Overdue and due-soon scans look at 200 records per check. A skipped run (conditions not met) is remembered, so a ticket changed later is not re-checked by the same scan workflow. No approval workflow builder: approvals remain the change and loan flows that already exist.
