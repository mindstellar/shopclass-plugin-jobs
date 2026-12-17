# Jobs

**1.0.0-beta1** · Tested on Shopclass 7.2.0.beta2.

Jobs adds job listings and private applications to Shopclass. Employers compare applicants, schedule interviews and keep private notes. Candidates track and withdraw applications.

![Applicants grouped by hiring stage in Careers](assets/screenshot-1.jpg)

## Requirements

- Shopclass 7.2.0 or later in classifieds mode; job structured data (JobPosting) needs Shopclass 7.3
- PHP 8.2 or later with Fileinfo
- A theme that renders listing hooks and custom routes. Careers includes dedicated layouts.

## Install

1. Put this folder in `oc-content/plugins/jobs`.
2. Open **Plugins → Manage plugins** and install Jobs.
3. In **Plugins → Jobs → Job settings**, choose when to require job details. The default requires them on a job board theme and makes them optional on other themes.
4. Set the site currency and enable user accounts.
5. Give existing hiring accounts the **Employer** role under **Users**. Check each owner before enabling a board with existing listings.

## Employer access

Jobs registers `jobs_employer`. By default, only admins can grant it. Under **Users → Settings → Roles**, choose whether members can request approval or start immediately. Requests appear under **Users → Requests**. Company profile visibility is independent of this permission.

**Allow employers to apply for other jobs** is on by default. Switch it off to block new submissions from employer accounts. Employers can still view and withdraw eligible applications. Only employers can post or edit jobs. On Careers this applies to every listing, even when job fields are optional. Other themes can keep ordinary listings open to everyone when job details are optional.

Removing the role hides the employer’s structured jobs from search and blocks new applications, applicant reviews and employer access to submitted PDFs. Reinstating the role restores access to eligible jobs and applications. Candidates keep their own records.

## Admin tools

Open **Plugins → Jobs**.

- **Overview** shows open jobs, recent applications, interviews and employer requests.
- **Applications** lets admins review cover notes and hide or restore submissions. The candidate sees the reason. While hidden, the employer loses access to the submission and its PDF.
- **Employers** lets admins verify a company or remove its badge. Changing the company name, website, email or Employer role invalidates verification.
- **Settings** controls job types, workplaces, salary visibility, deadlines, external links, applications and PDF storage.

## Hiring

Each job has a workplace, job type, pay range, pay period, closing date, responsibilities and requirements. The closing date includes that whole day in the site time zone. Employers can close or reopen applications from their job menu before the deadline. Minimum-pay searches compare the lower end of the range and the pay period.

Applicants can upload a PDF or pick one of five saved resumes. A cover note is optional. The default resume is selected first.

In **Applicants**, search by name or email and filter by job. **Board** shows the latest five applicants at each stage. Drag a card or use **Move** to review, shortlist, schedule an interview, make an offer or decline. Open the full list for older applicants.

## Interviews

Choose the date, time zone and duration. Paste a Zoom, Google Meet or Microsoft Teams link from your meeting provider. You can leave it blank for an in-person interview. Include directions in the interview instructions. Keep internal feedback in the private notes field.

The browser shows local times. Both participants can download a private calendar event. After a change, download the updated event. The plugin does not create video rooms or sync external calendars.

**Email candidates before a scheduled interview** is enabled by default. Shopclass checks for reminders within 24 hours of the interview. Set up mail and run Shopclass cron regularly for low-traffic sites. Reminders link to the signed-in application.

## Application updates

Candidates see stage changes and interview details in their account. Enable status emails to notify candidates when their stage changes or an employer changes the interview time, duration, link or instructions. Emails omit private notes and interview details.

To let employers send applicants to an external website, enable **Application links** in **Job settings**. That site handles its own applications and eligibility checks. Disabling external links pauses those jobs until the employer switches to local applications or links are enabled again. Shopclass handles saved-search email alerts.

![Applications and recommendations in Careers](assets/screenshot-2.jpg)

## Careers theme

Candidates can name up to 20 searches under **Saved** without subscribing to alerts. Recommendations use categories from saved jobs and past applications. Employers can compare views, saves and on-site applications on the jobs dashboard.

![Interview and application history in Careers](assets/screenshot-3.jpg)

## Privacy and removal

Resumes are stored in the database. The default size limit is 2 MB. Choose 1–10 MB within the server limit. Files are kept indefinitely by default. A retention period of 30, 90, 180 or 365 days also applies to existing PDFs. Expired files become unavailable immediately and are deleted in batches. Each application keeps its own copy, so changing a saved resume leaves earlier submissions intact.

Only the candidate and the original employer who still owns the job can download the submitted resume. Candidates may withdraw before an offer or decline. Withdrawal removes employer access. Each candidate can apply once per job. Private hiring notes stay out of the candidate view and export.

Protect database backups as personal data. Deleting a job or either account deletes the related applications, PDFs and notes. Deactivating Jobs keeps the data. Uninstalling it deletes the plugin tables, including applications, resumes, notes and job details. It also removes saved searches. Core listings remain.

## Tests

Run these from the plugin folder with `SHOPCLASS_ROOT` pointing to a Shopclass checkout with Composer dependencies installed.

```sh
php tests/listings.php
php tests/applications.php
php tests/interviews.php
php tests/status-mail.php
php tests/structured-data.php
php tools/make-pot.php
```

On a test installation with Jobs enabled, two employers, one candidate and an open job, run `php oc-content/plugins/jobs/tests/applications-db.php` from the site root. With a submitted PDF, also run `php oc-content/plugins/jobs/tests/retention-db.php`. Run `php oc-content/plugins/jobs/tests/resumes-db.php` to check the resume library. The database tests roll back their changes.
