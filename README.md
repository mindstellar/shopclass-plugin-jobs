# Jobs

Jobs adds structured job listings and private applications to Shopclass classifieds. Employers can compare applicants, record interview details and keep private notes. Candidates can track their applications and withdraw them.

## Requirements

- Shopclass 7.2.0 or later in classifieds mode
- PHP 8.2 or later with Fileinfo
- A theme that renders listing hooks and custom routes. Careers includes dedicated layouts.

## Install

1. Put this folder in `oc-content/plugins/jobs`.
2. Open **Plugins → Manage plugins** and install Jobs.
3. In **Plugins → Jobs**, choose when to require job details. The default requires them on a job board theme and makes them optional on other themes.
4. Set the site currency and require registered users to post. Only a listing with an owner can receive applications.

## Hiring

Each job has a workplace, job type, pay range, pay period, closing date, responsibilities and requirements. The closing date includes that whole day in the site time zone. Employers can close or reopen applications from their job menu before the deadline. Minimum-pay searches compare the lower end of the range and the pay period.

Applicants sign in and submit a PDF and an optional note. The hiring account can move a submission through review, interview, offer or decline. Candidates see stage changes and interview details in their account. Updates are shown on the dashboards. Shopclass handles saved-search email alerts.

## Privacy and removal

Resumes are limited to 2 MB and stored in the database. Each application keeps its own copy. Changing a saved resume leaves earlier submissions intact.

Only the candidate and the original employer who still owns the job can download the submitted resume. Candidates may withdraw before an offer or decline. Withdrawal removes employer access. Each candidate can apply once per job. Private hiring notes stay out of the candidate view and export.

Protect database backups as personal data. Deleting a job or either account deletes the related applications, PDFs and notes. Deactivating Jobs keeps the data. Uninstalling it deletes the plugin tables, including applications, resumes, notes and job details. Core listings remain.

## Tests

Run these from the plugin folder with `SHOPCLASS_ROOT` pointing to a Shopclass checkout with Composer dependencies installed.

```sh
php tests/listings.php
php tests/applications.php
php tools/make-pot.php
```

On a test installation with Jobs enabled, at least three accounts and a job, run `php oc-content/plugins/jobs/tests/applications-db.php` from the site root. The test rolls back its changes.
