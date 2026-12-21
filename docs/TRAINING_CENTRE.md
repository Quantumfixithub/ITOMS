# Training centre (Phase 13)

An internal place where staff learn how to use ITOMS and follow IT procedures. It replaces the old Learning hub. There are no certificates, no exams, no course marketplace and no external platform list.

## What a lesson holds
Title, short summary, written tutorial, steps, FAQs, category, optional department, minutes to complete, tags, one optional external video link (opened by the visitor's own browser, never fetched by ITOMS), and up to 12 files (PDF, PNG, JPG, GIF, MP4, WebM, 4 MB each on the default limit). Files are stored in `itoms_private/storage/private_uploads`, checked by extension and real content type, and served only through `/learning/files/{id}` to people who may open the lesson.

In the lesson form, steps and FAQs are one per line: `Title | details` and `Question | answer`.

## Who can do what
| Permission | Allows |
|---|---|
| learning.view | Browse published lessons, search, mark complete, see own progress |
| learning.create | Write lessons and edit own drafts, attach files |
| learning.edit | Edit any lesson (also after it is published) |
| learning.approve | Publish, unpublish, feature (max 6), reorder |
| learning.manage | Manage page, delete lessons, categories, employee progress, CSV export |
| settings.manage | Load/remove starter lessons, run the old-content cleanup |

Roles are changed from the Control Centre. Employees never edit official content unless you grant them a permission. A lesson aimed at a department is hidden from everyone else, except people who maintain lessons.

## Progress
Opening a published lesson records it as in progress. Mark complete or not finished from the lesson page. "Continue where you stopped" and "My progress" list unfinished lessons, most recent first. Drafts record nothing.

## Starter lessons
Twenty lessons (orientation, signing in, tickets, tracking, talking to technicians, requests, catalogue, borrowing and returning equipment, knowledge base, troubleshooting, Wi-Fi, printers, email, passwords, cybersecurity, software, hardware, policies, onboarding). Load them from Manage training. They arrive as drafts and are labelled as starters. Read each one and change it to match your own procedures before publishing. Removing starters keeps any you edited.

## Cleaning up the old Learning hub
Migration 0010 only adds tables. Nothing is deleted until a Super Admin opens Manage training and types REMOVE. The action first writes `itoms_private/storage/backups/learning-cleanup-<time>.json.gz`, copies every row into `learning_cleanup_archive`, then deletes the old rows in one transaction. If the backup cannot be written, nothing is removed. Users, tickets, assets, permissions and lessons are untouched. The old tables stay in place, empty and unused, so a restore is possible.
Old categories are removed only when they were sample content and no lesson uses them.

## Limits
Video files play without seeking on some browsers because the server does not support range requests, and the 4 MB limit makes MP4 files small. Use the external video link for anything longer. Progress is per lesson, not per step.
