<?php

$field = static fn (string $label, string $type = 'text', string $rules = 'nullable|string|max:255', array $extra = []): array => compact('label', 'type', 'rules') + $extra;
$text = static fn (string $label): array => $field($label, 'textarea', 'nullable|string|max:20000');
$required = static fn (string $label): array => $field($label, 'text', 'required|string|max:255');
$choice = static fn (string $label, array $options): array => $field($label, 'select', 'required|in:'.implode(',', $options), ['options' => $options]);
$ref = static fn (string $label, string $source, bool $required = true): array => $field($label, 'reference', ($required ? 'required' : 'nullable').'|integer|exists:'.$source.',id', ['source' => $source]);
$num = static fn (string $label, int $min = 0, int $max = 1000000): array => $field($label, 'number', "required|integer|min:$min|max:$max");
// Shown under "More details" on a form: the columns a contacts sheet brings that staff rarely type.
$more = static fn (string $label, string $type = 'text', string $rules = 'nullable|string|max:255'): array => $field($label, $type, $rules, ['more' => true]);
$money = static fn (string $label): array => $field($label, 'money', 'required|numeric|min:0|max:1000000');
$date = static fn (string $label, bool $required = true): array => $field($label, 'date', ($required ? 'required' : 'nullable').'|date_format:Y-m-d');
$bool = static fn (string $label): array => $field($label, 'checkbox', 'boolean');
$image = static fn (string $label, string $hint = 'JPG, PNG or WebP, up to 5 MB. Shown on the website.'): array => $field($label, 'image', 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120', ['hint' => $hint]);
$active = $choice('Status', ['active', 'inactive']);
$module = static fn (string $title, string $group, string $icon, array $fields, array $extra = []): array => compact('title', 'group', 'icon', 'fields') + $extra;

$config = [
    'modules' => [
        'clients' => $module('Clients', 'Your clinic', 'users', [
            'first_name' => $field('First name'), 'middle_name' => $field('Middle name'), 'last_name' => $field('Last name'),
            'name' => $required('Full name'), 'email' => $field('Email', 'email', 'nullable|email|max:255'), 'phone' => $field('Phone'), 'birth_date' => $date('Date of birth', false), 'address' => $text('Address'), 'occupation' => $field('Occupation'), 'emergency_name' => $field('Emergency contact name'), 'emergency_phone' => $field('Emergency contact number'), 'alerts' => $text('Allergies & alerts'), 'notes' => $text('Notes'), 'marketing_consent' => $bool('Marketing opt-in recorded'), 'status' => $active,
            'phone_type' => $more('Phone label'), 'phone_2' => $more('Second phone'), 'phone_2_type' => $more('Second phone label'),
            'name_prefix' => $more('Name prefix'), 'name_suffix' => $more('Name suffix'), 'nickname' => $more('Nickname'), 'file_as' => $more('File as'),
            'phonetic_first_name' => $more('Phonetic first name'), 'phonetic_middle_name' => $more('Phonetic middle name'), 'phonetic_last_name' => $more('Phonetic last name'),
            'organization_name' => $more('Organization name'), 'organization_title' => $more('Organization title'), 'organization_department' => $more('Organization department'),
            'labels' => $more('Labels', 'textarea', 'nullable|string|max:5000'), 'photo_url' => $more('Photo link', 'text', 'nullable|string|max:2000'), 'other_details' => $more('Other details', 'textarea', 'nullable|string|max:20000'),
        ]),
        'appointments' => $module('Appointments', 'Your clinic', 'calendar-alt', [
            'client_id' => $ref('Client', 'clients'), 'service_id' => $ref('Treatment / service', 'services'), 'staff_id' => $ref('Practitioner', 'staff', false) + ['hint' => 'Leave empty to choose at check-in.'], 'room_id' => $ref('Room / chair', 'resources', false), 'device_id' => $ref('Device', 'resources', false), 'client_package_id' => $ref('Client package', 'client_packages', false), 'waitlist_id' => $ref('Waitlist entry (optional)', 'waitlist', false), 'starts_at' => $field('Start time', 'datetime-local', 'required|date_format:Y-m-d\TH:i'), 'duration' => $num('Duration (minutes)', 5, 480), 'buffer' => $num('Buffer (minutes)', 0, 120), 'status' => $choice('Status', ['confirmed', 'checked_in', 'completed', 'cancelled', 'no_show']), 'notes' => $text('Booking notes'),
        ]),
        'blocked_times' => $module('Blocked time', 'Your clinic', 'ban', ['staff_id' => $ref('Practitioner', 'staff'), 'starts_at' => $field('From', 'datetime-local', 'required|date'), 'ends_at' => $field('Until', 'datetime-local', 'required|date|after:starts_at'), 'reason' => $required('Reason')], ['parent' => 'appointments']),
        'waitlist' => $module('Waitlist', 'Your clinic', 'clock', ['client_id' => $ref('Client', 'clients'), 'service_id' => $ref('Service', 'services'), 'preferred_date' => $date('Preferred date'), 'notes' => $text('Preferences'), 'status' => $choice('Status', ['waiting', 'contacted', 'booked', 'closed'])], ['parent' => 'appointments']),
        'follow_ups' => $module('Follow-ups', 'Your clinic', 'phone-alt', ['client_id' => $ref('Client', 'clients'), 'service_id' => $ref('Treatment', 'services', false), 'appointment_id' => $ref('After this visit', 'appointments', false), 'due_on' => $date('Follow up on'), 'reason' => $required('Reason'), 'assigned_to' => $ref('Who follows up', 'users', false), 'status' => $choice('Status', ['open', 'contacted', 'booked', 'closed']), 'notes' => $text('Notes')]),
        'website_messages' => $module('Website messages', 'Your clinic', 'envelope-open-text', ['name' => $required('Name'), 'email' => $field('Email', 'email', 'nullable|email|max:255'), 'phone' => $field('Phone', 'text', 'nullable|string|max:40'), 'topic' => $field('Asked about', 'text', 'nullable|string|max:150'), 'message' => $field('Message', 'textarea', 'required|string|max:5000'), 'status' => $choice('Status', ['new', 'answered', 'closed']), 'notes' => $text('Staff notes')], ['deletable' => true]),
        'treatment_records' => $module('Treatment records', 'Care & treatments', 'notes-medical', ['appointment_id' => $ref('Appointment', 'appointments'), 'assessment' => $field('Assessment', 'textarea', 'required|string|max:20000'), 'treatment' => $field('Treatment performed', 'textarea', 'required|string|max:20000'), 'aftercare' => $text('Aftercare'), 'follow_up_on' => $date('Follow-up date', false), 'status' => $choice('Status', ['draft', 'finalized'])]),
        'record_amendments' => $module('Record amendments', 'Care & treatments', 'history', ['treatment_record_id' => $ref('Treatment record', 'treatment_records'), 'note' => $field('Amendment', 'textarea', 'required|string|max:20000')], ['parent' => 'treatment_records', 'immutable' => true, 'permission' => 'treatment_records']),
        'packages' => $module('Plans & packages', 'Care & treatments', 'layer-group', ['name' => $required('Package name'), 'service_id' => $ref('Treatment it covers', 'services'), 'sessions' => $num('Sessions included', 1, 100), 'valid_days' => $num('Valid for (days)', 1, 3650), 'price_cents' => $money('Package price'), 'description' => $text('Description (shown on the website)'), 'online_sale' => $bool('Clients can buy this online'), 'status' => $active]),
        'client_packages' => $module('Client packages', 'Care & treatments', 'ticket-alt', ['client_id' => $ref('Client', 'clients'), 'package_id' => $ref('Package', 'packages'), 'starts_on' => $date('Start date')], ['parent' => 'packages', 'immutable' => true, 'permission' => 'packages']),
        'form_templates' => $module('Forms & consent', 'Care & treatments', 'file-signature', ['name' => $required('Form name'), 'kind' => $field('Type', 'select', 'nullable|in:intake,consent,aftercare,other', ['options' => ['intake', 'consent', 'aftercare', 'other']]), 'content' => $field('Agreement text (shown above the signature)', 'textarea', 'nullable|string|max:20000'), 'status' => $active], ['custom_editor' => true]),
        'consents' => $module('Signed forms', 'Care & treatments', 'shield-alt', ['client_id' => $ref('Client', 'clients'), 'appointment_id' => $ref('Appointment', 'appointments', false), 'form_template_id' => $ref('Form template', 'form_templates'), 'responses' => $field('Client’s answers (if the form asks anything)', 'textarea', 'nullable|string|max:20000'), 'signed_name' => $required('Client’s full name'), 'signature' => $field('Client’s signature', 'signature', 'required|string|max:60000'), 'acknowledged' => $field('The client read this form and signed it themselves', 'checkbox', 'accepted')], ['parent' => 'form_templates', 'immutable' => true, 'permission' => 'form_templates']),
        'photos' => $module('Progress photos', 'Care & treatments', 'images', ['client_id' => $ref('Client', 'clients'), 'appointment_id' => $ref('Appointment', 'appointments', false), 'caption' => $required('Caption'), 'stage' => $choice('Stage', ['before', 'during', 'after', 'document']), 'taken_on' => $date('Captured on'), 'file' => $field('Private image / PDF (max 10 MB)', 'file', 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:10240')], ['immutable' => true]),
        'services' => $module('Services & pricing', 'Business', 'spa', [
            'name' => $required('Treatment name'), 'category_id' => $ref('Category', 'service_categories'), 'description' => $text('Description'), 'image_path' => $image('Picture'),
            'duration' => $num('Treatment time (minutes)', 5, 480), 'buffer' => $num('Clean-up after (minutes)', 0, 120) + ['hint' => 'Kept free after the treatment, before the next booking.'],
            'slot_minutes' => $field('Start times every', 'select', 'nullable|in:15,30,45,60,90,120', ['options' => [['', 'Clinic default'], ['15', 'Every 15 minutes'], ['30', 'Every 30 minutes'], ['45', 'Every 45 minutes'], ['60', 'Every hour'], ['90', 'Every 1½ hours'], ['120', 'Every 2 hours']], 'hint' => 'Gap between the times clients can pick. Clinic default is set in Clinic settings.']),
            'capacity' => $field('Clients at the same time', 'number', 'nullable|integer|min:1|max:20', ['hint' => 'How many clients can have this treatment at once, for example 2 if you have two machines.']),
            'hours' => $field('Days and times', 'schedule', 'nullable|json'),
            'price_cents' => $money('Price') + ['hint' => 'Before tax. Tax is added on the invoice.'],
            'required_room_id' => $ref('Required room / chair', 'resources', false), 'required_device_id' => $ref('Required device', 'resources', false),
            'online_booking' => $bool('Clients can book this online') + ['hint' => 'Shows on your booking page. If unticked, only your staff can book it.'],
            'requires_consent' => $bool('Client must sign a consent form') + ['hint' => 'The visit cannot be marked Completed until the signed form is saved.'],
            'booking_consent_template_id' => $ref('Consent form for online booking (optional)', 'form_templates', false) + ['hint' => 'Clients read and sign it while they book.'],
            'status' => $active,
        ], ['deletable' => true]),
        'service_categories' => $module('Service categories', 'Business', 'tags', ['name' => $required('Category name'), 'color' => $field('Color', 'color', 'required|regex:/^#[a-fA-F0-9]{6}$/'), 'description' => $text('Description (shown on the website)'), 'image_path' => $image('Picture')], ['parent' => 'services', 'permission' => 'services', 'deletable' => true]),
        'staff' => $module('Team', 'Business', 'user-friends', ['name' => $required('Name'), 'specialty' => $required('Specialty'), 'email' => $field('Email', 'email', 'nullable|email|max:255'), 'user_id' => $ref('Linked login', 'users', false), 'starts_at' => $field('Work starts', 'time', 'required|date_format:H:i'), 'ends_at' => $field('Work ends', 'time', 'required|date_format:H:i|after:starts_at'), 'break_start' => $field('Break starts', 'time', 'nullable|date_format:H:i'), 'break_end' => $field('Break ends', 'time', 'nullable|date_format:H:i|after:break_start'), 'working_days' => $field('Working days', 'multiselect', 'required|array|min:1', ['options' => ['0','1','2','3','4','5','6']]), 'color' => $field('Calendar color', 'color', 'required|regex:/^#[a-fA-F0-9]{6}$/'), 'status' => $active], ['screen' => false]),
        'resources' => $module('Rooms & devices', 'Business', 'door-open', ['name' => $required('Resource name'), 'type' => $choice('Type', ['room', 'chair', 'device']), 'status' => $active], ['parent' => 'services', 'permission' => 'staff']),
        'products' => $module('Products', 'Business', 'box-open', ['name' => $required('Product name'), 'sku' => $required('SKU / code'), 'supplier_id' => $ref('Supplier', 'suppliers', false), 'price_cents' => $money('Price'), 'cost_cents' => $money('Cost'), 'stock' => $field('In stock now', 'number', 'nullable|integer|min:0|max:100000', ['hint' => 'Change it after a delivery or a count. Sales lower it by themselves.']), 'reorder_level' => $num('Warn when stock falls to'), 'description' => $text('Description (shown on the website)'), 'image_path' => $image('Picture'), 'online_sale' => $bool('Clients can buy this online'), 'status' => $active]),
        'suppliers' => $module('Suppliers', 'Business', 'truck', ['name' => $required('Supplier'), 'email' => $field('Email', 'email', 'nullable|email|max:255'), 'phone' => $field('Phone')], ['parent' => 'products', 'permission' => 'products']),
        'stock_movements' => $module('Stock ledger', 'Business', 'exchange-alt', ['product_id' => $ref('Product', 'products'), 'quantity' => $field('Quantity (+ receipt / − consumption)', 'number', 'required|integer|not_in:0|min:-100000|max:100000'), 'reason' => $required('Reason'), 'batch' => $field('Batch / lot'), 'expires_on' => $date('Expiry date', false), 'treatment_record_id' => $ref('Treatment record', 'treatment_records', false)], ['parent' => 'products', 'immutable' => true, 'permission' => 'products']),
        'orders' => $module('Orders', 'Business', 'shopping-bag', [], ['custom' => true]),
        'invoices' => $module('Payments & invoices', 'Business', 'file-invoice-dollar', [], ['custom' => true]),
        'payment_methods' => $module('Payment methods', 'Business', 'money-bill-wave', ['name' => $required('Method name'), 'active' => $bool('Active')], ['parent' => 'invoices', 'permission' => 'invoices', 'readonly' => true]),
        'gift_cards' => $module('Gift cards', 'Business', 'gift', [], ['custom' => true]),
        'membership_plans' => $module('Memberships & rewards', 'Business', 'crown', ['name' => $required('Plan name'), 'price_cents' => $money('Price'), 'valid_days' => $num('Validity in days', 1, 3650), 'benefits' => $field('Benefits', 'textarea', 'required|string|max:10000'), 'points_per_dollar' => $num('Points per dollar paid', 0, 100)], ['hidden' => true]),
        'memberships' => $module('Client memberships', 'Business', 'id-card', ['client_id' => $ref('Client', 'clients'), 'membership_plan_id' => $ref('Plan', 'membership_plans'), 'starts_on' => $date('Starts on'), 'status' => $choice('Status', ['active', 'cancelled'])], ['parent' => 'membership_plans', 'permission' => 'membership_plans', 'hidden' => true]),
        'reward_entries' => $module('Rewards ledger', 'Business', 'gift', ['client_id' => $ref('Client', 'clients'), 'points' => $field('Points (+ earn / − redeem)', 'number', 'required|integer|not_in:0|min:-100000|max:100000'), 'reason' => $required('Reason')], ['parent' => 'membership_plans', 'immutable' => true, 'permission' => 'membership_plans', 'hidden' => true]),
        'tasks' => $module('CRM & tasks', 'Business', 'check-circle', ['title' => $required('Task'), 'client_id' => $ref('Client', 'clients', false), 'assigned_to' => $ref('Assigned to', 'users', false), 'due_on' => $date('Due date'), 'priority' => $choice('Priority', ['normal', 'high', 'urgent']), 'status' => $choice('Status', ['open', 'in_progress', 'completed']), 'notes' => $text('Details')], ['hidden' => true]),
        'leads' => $module('Leads', 'Business', 'user-plus', ['name' => $required('Name'), 'email' => $field('Email', 'email', 'nullable|email|max:255'), 'phone' => $field('Phone'), 'service_id' => $ref('Interested service', 'services', false), 'source' => $choice('Source', ['website', 'phone', 'walk_in', 'referral', 'social']), 'status' => $choice('Stage', ['new', 'contacted', 'qualified', 'lost']), 'notes' => $text('Notes')], ['parent' => 'tasks', 'permission' => 'tasks', 'hidden' => true]),
        'campaigns' => $module('Marketing & reminders', 'Business', 'bullhorn', ['name' => $required('Campaign name'), 'channel' => $choice('Channel', ['email', 'sms', 'whatsapp']), 'audience' => $choice('Audience', ['all_opted_in', 'birthday_month', 'active_members']), 'subject' => $required('Subject'), 'body' => $field('Message — use {name}', 'textarea', 'required|string|max:10000'), 'scheduled_at' => $field('Schedule for', 'datetime-local', 'nullable|date')]),
        'message_outbox' => $module('Message outbox', 'Business', 'envelope', [], ['parent' => 'campaigns', 'readonly' => true, 'permission' => 'campaigns']),
        'website_pages' => $module('Website studio', 'Manage', 'globe', ['title' => $required('Page title'), 'slug' => $field('URL slug', 'text', 'required|alpha_dash|max:100'), 'content' => $field('Page content', 'textarea', 'required|string|max:50000'), 'status' => $choice('Status', ['draft', 'published'])]),
        'website_faqs' => $module('Website FAQs', 'Manage', 'question-circle', ['question' => $required('Question'), 'answer' => $field('Answer', 'textarea', 'required|string|max:5000', ['hint' => 'You can write {phone}, {email}, {clinic} or {notice}: the website fills in your own details.']), 'sort_order' => $field('Position', 'number', 'required|integer|min:0|max:100000', ['hint' => 'Lower numbers show first.']), 'status' => $active], ['deletable' => true]),
        'users' => $module('Users', 'Manage', 'user-lock', ['name' => $required('Name'), 'email' => $field('Email', 'email', 'required|email|max:255'), 'phone' => $field('Phone'), 'role_id' => $ref('User type / role', 'roles'), 'password' => $field('Password (leave blank to keep)', 'password', 'nullable|string|min:12|max:100'), 'active' => $bool('Active'), 'bookable' => $bool('Clients can book this person')]),
        'roles' => $module('Roles & permissions', 'Manage', 'key', ['name' => $required('Role name'), 'description' => $text('Description')], ['custom' => true, 'permission' => 'access']),
        'menu_items' => $module('Sidebar builder', 'Manage', 'sitemap', ['label' => $required('Label'), 'parent_id' => $ref('Parent item', 'menu_items', false), 'module' => $field('Module key'), 'icon' => $field('Font Awesome icon'), 'sort_order' => $num('Position', 0, 1000), 'active' => $bool('Visible')], ['permission' => 'access']),
        'audit_logs' => $module('Activity log', 'Manage', 'history', [], ['readonly' => true, 'permission' => 'access']),
    ],
];

// Hidden for everyone, including the public links to website pages. Saved records are kept; remove a key to bring its screen back.
// Notes added to a finalized treatment record are shown inside the record. Stock changes are made on the product itself.
foreach (['website_pages', 'menu_items', 'record_amendments', 'stock_movements', 'campaigns', 'message_outbox'] as $hidden) {
    $config['modules'][$hidden]['hidden'] = true;
}

// Rooms, chairs and devices are hidden unless CLINIC_ROOMS_AND_DEVICES=true is set in .env.
// Availability then depends only on the practitioner's hours, breaks, blocked time and each session's buffer.
if (! env('CLINIC_ROOMS_AND_DEVICES', false)) {
    unset($config['modules']['services']['fields']['required_room_id'], $config['modules']['services']['fields']['required_device_id']);
    unset($config['modules']['appointments']['fields']['room_id'], $config['modules']['appointments']['fields']['device_id']);
    $config['modules']['resources']['hidden'] = true;
}

// One clinic, one location: the button that adds another branch is hidden unless CLINIC_ADD_BRANCHES=true is set in .env.
// Branches themselves keep working, so a clinic that already has several is not affected.
$config['add_branches'] = (bool) env('CLINIC_ADD_BRANCHES', false);

// Only booking is public for now: the website's own pages (home, about, treatments, shop, contact) stay closed
// unless CLINIC_WEBSITE=true is set in .env. While they are closed, the links to them are hidden on the booking,
// cart and account pages, and a visitor who asks for one of them is taken to the booking page.
$config['website'] = (bool) env('CLINIC_WEBSITE', false);

// Every client gets a client number of their own. The first client gets this one and each new client the next:
// 2700001, 2700002, 2700003. App\Services\ClientNumbers hands them out.
$config['first_client_number'] = 2700001;

// Codes for a client's online account (to sign up, or to choose a new password) go out by email. A server with
// no email service yet (MAIL_MAILER=log) cannot deliver them, so there the clinic stands in for the code:
// see App\Services\CustomerAccounts. CLINIC_EMAIL_CODES=true or false overrides this.
$config['email_codes'] = (bool) env('CLINIC_EMAIL_CODES', env('MAIL_MAILER', 'log') !== 'log');

return $config;
