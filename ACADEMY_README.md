# Academy: Management, Staff Profiles and Settings

This guide explains the three sections in the **Academy** menu, how to use
them, and how they are implemented. The administrative screens are available
to the founder/CEO (`CEO`) account. The management and staff pages on the
public website do not require a login.

## Before using the screens

1. Install the project's PHP dependencies with `composer install` and
   configure the application and database.
2. Run `php artisan migrate` to create the required tables.
3. Configure public storage and, if the link does not already exist, run
   `php artisan storage:link` so public profile photos can be displayed.
4. Sign in with an account whose linked person's role is **CEO**, then open
   **Academy** in the sidebar.

The admin URLs normally begin with `/admin`; the prefix is configurable in
[`config/backpack/base.php`](config/backpack/base.php).

## 1. Management

**Purpose:** Maintain the board and management profiles displayed at
[`/management`](routes/web.php).

### Using it

1. Open **Academy > Management** and create a management member.
2. Enter the first name, last name and title. A description and photo are
   optional.
3. Set **Display order**: lower numbers appear first. Turn **Published** on
   to show the profile on the public page; unpublished profiles stay in the
   admin list.
4. Save the record. Use the row's edit and delete actions to maintain it.

Photos accept JPEG, PNG or WebP up to 4 MB. The public page shows initials
when no photo is available. The first published profile is displayed as the
featured management member.

### How it is built

- The founder-only `Route::crud('management-member', ...)` is registered in
  [`routes/backpack/custom.php`](routes/backpack/custom.php). The sidebar link
  is in [`menu_items.blade.php`](resources/views/vendor/backpack/ui/inc/menu_items.blade.php).
- [`ManagementMemberCrudController`](app/Http/Controllers/Admin/ManagementMemberCrudController.php)
  configures Backpack list, create, update, show and delete operations. Its
  form and list define the fields and use a custom edit/delete actions column.
- [`ManagementMemberRequest`](app/Http/Requests/ManagementMemberRequest.php)
  validates the fields, photo and display order. The order is an integer from
  0 to 65535; publication defaults to off.
- [`ManagementMember`](app/Models/ManagementMember.php) stores the profile in
  `management_members`, provides the `published` scope and full name, and
  deletes its public-disk photo when the record is deleted. The table is
  created by the [management migration](database/migrations/2026_09_30_100000_create_management_members_table.php).
- The public [`ManagementController`](app/Http/Controllers/ManagementController.php)
  fetches published profiles ordered by display order, last name and first
  name. [`management/index.blade.php`](resources/views/management/index.blade.php)
  and its [card partial](resources/views/management/partials/member-card.blade.php)
  render them.

## 2. Staff Profiles

**Purpose:** Choose existing people to display as staff on the public
[`/staffs`](routes/web.php) page. This is a public profile, not a separate
employee account.

### Using it

1. Create or update the person's record in **People**, assigning the
   **Staff** (`STF`) or **Administrator** (`ADM`) role.
2. Open **Academy > Staff Profiles** and create a profile for that person.
3. Optionally add a description, choose a display order and enable
   **Published**, then save.
4. Edit or delete the profile using its row actions. A person can have only
   one staff profile.

The public card takes the person's name, photo and occupation from the
underlying person record, and the description from the staff profile. Without
a photo, it displays initials; without an occupation, it says “Staff member”.
Only published profiles whose linked person still has a Staff or Administrator
role appear publicly.

### How it is built

- The founder-only `Route::crud('staff-member', ...)` is registered in
  [`routes/backpack/custom.php`](routes/backpack/custom.php).
- [`StaffMemberCrudController`](app/Http/Controllers/Admin/StaffMemberCrudController.php)
  configures the Backpack operations and offers eligible people in the person
  selector.
- [`StaffMemberRequest`](app/Http/Requests/StaffMemberRequest.php) validates
  the role, unique person, optional description, display order and published
  flag. Publication defaults to off and display order accepts 0 to 65535.
- [`StaffMember`](app/Models/StaffMember.php) belongs to
  [`Person`](app/Models/Person.php). The
  [staff migration](database/migrations/2026_10_14_120000_create_staff_members_table.php)
  creates `staff_members`, makes `person_id` unique and restricts deleting a
  linked person while the profile exists.
- [`StaffController`](app/Http/Controllers/StaffController.php) loads published,
  eligible profiles ordered by display order and person ID.
  [`staffs/index.blade.php`](resources/views/staffs/index.blade.php) and its
  [card partial](resources/views/staffs/partials/member-card.blade.php) render
  the public page.

## 3. Academy Settings

**Purpose:** Maintain shared school details, branding, payment details and
private school documents. Unlike the two profile sections, this is a custom
settings screen, not a Backpack `Route::crud` resource.

### Settings tab

Open **Academy > Academy Settings** as CEO. Enter the academy name, address,
phone, email and CEO name; website is optional. Upload a logo and CEO
signature if needed, complete the bank payment instruction and fee payment
details as appropriate, then select **Save Settings**.

- Logo: PNG or JPEG, up to 2 MB and 3000 x 3000 pixels.
- CEO signature: PNG or JPEG, up to 1 MB and 2000 x 2000 pixels.
- Bank payment instruction fields are optional when saving settings; other
  workflows may require them before approval or dispatch.
- Fee bank name, account name and account number must be provided together
  if any is entered. Account numbers must have 10 digits.

These settings are used by school documents and other features including
payroll, expenses, registration forms and fee invoices. Some published or
approved documents preserve a snapshot rather than following later changes.

### Documents tab

Enter a title, choose a file and select **Upload**. Use the row actions to
download or delete a document. Accepted formats are PDF, Word, Excel,
PowerPoint and text (`pdf`, `doc`, `docx`, `xls`, `xlsx`, `ppt`, `pptx`,
`txt`), up to 20 MB. Deleting a document removes its record and stored file.

### How it is built

- Named routes for viewing/updating settings, viewing branding images and
  uploading/downloading/deleting documents are in
  [`routes/backpack/custom.php`](routes/backpack/custom.php), under
  [`EnsureFounder`](app/Http/Middleware/EnsureFounder.php).
- [`AcademySettingsController`](app/Http/Controllers/Admin/AcademySettingsController.php)
  checks the founder role, validates inputs and saves the single settings row
  with ID `1`. It also handles the document and image endpoints.
- [`AcademySetting`](app/Models/AcademySetting.php) uses `academy_settings`,
  created by the [payroll migration](database/migrations/2026_10_03_200000_create_payroll_tables.php)
  and extended by the [fee-details migration](database/migrations/2026_11_07_120000_add_fee_payment_details_to_academy_settings.php).
  [`AcademyDocument`](app/Models/AcademyDocument.php) uses the separate
  [`academy_documents` table](database/migrations/2026_10_14_100000_create_academy_documents_table.php).
- [`payroll/settings.blade.php`](resources/views/payroll/settings.blade.php)
  contains the two tabs, forms, image previews and document actions.
- Logo, signature and school documents use the private `local` disk
  (`storage/app/private` in the current
  [filesystem configuration](config/filesystems.php)). Authorized controller
  routes serve them; do not expose that directory publicly. Management and
  staff profile photos instead use public storage for the public website.

## Developer checks

The following existing tests cover parts of these screens and their consumers:

```powershell
php vendor\phpunit\phpunit\phpunit tests\Feature\StaffPageTest.php
php vendor\phpunit\phpunit\phpunit tests\Feature\PayrollTest.php --filter test_settings_uploads_are_private_and_only_ceo_controls_signature
php vendor\phpunit\phpunit\phpunit tests\Feature\StudentFeeTest.php --filter test_fee_payment_details_require_a_complete_account_and_founder_access
```

[`AcademyDocumentTest`](tests/Feature/AcademyDocumentTest.php) also covers
document uploads, but its upload test currently expects administrator access
while the routes and controller require the founder role. Reconcile that test
with the current access rules before relying on it as a passing check.
