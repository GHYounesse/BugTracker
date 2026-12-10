<?php

namespace App\Command;

use App\Entity\Attachment;
use App\Entity\Category;
use App\Entity\Comment;
use App\Entity\Issue;
use App\Entity\IssueActivity;
use App\Entity\Notification;
use App\Entity\Project;
use App\Entity\ProjectMember;
use App\Entity\User;
use App\Security\DemoAccounts;
use App\Service\NotificationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;


#[AsCommand(name: 'app:seed-demo-data', description: 'Seed a realistic demo workspace (team, projects, issues, comments, activity, notifications)')]
class SeedDemoDataCommand extends Command
{
    private const PASSWORD = DemoAccounts::PASSWORD;

    /**
     * username => [display name, global roles, ['project name' => project role, ...], active?]
     *
     * @var array<string, array{0: string, 1: string[], 2: array<string, string>, 3?: bool}>
     */
    private const USERS = [
        
        'demo.admin' => ['Demo Admin', ['ROLE_ADMIN'], []],
        'demo.owner' => ['Demo Project Admin', [], ['RBAC Demo Project' => ProjectMember::ROLE_ADMIN, 'Marketing Website' => ProjectMember::ROLE_ADMIN]],
        'demo.manager' => ['Demo Project Manager', [], ['RBAC Demo Project' => ProjectMember::ROLE_MANAGER]],
        'demo.member' => ['Demo Project Member', [], ['RBAC Demo Project' => ProjectMember::ROLE_MEMBER]],
        'demo.guest' => ['Demo Outsider', [], []],

        'amina.k' => ['Amina Khalil', [], ['Customer Portal' => 'admin', 'Mobile App' => 'manager']],
        'diego.m' => ['Diego Marín', [], ['Customer Portal' => 'manager', 'Billing Service' => 'member', 'Legacy Intranet' => 'admin']],
        'priya.s' => ['Priya Shah', [], ['Customer Portal' => 'member', 'Billing Service' => 'admin', 'Mobile App' => 'member']],
        'tom.w' => ['Tom Weber', [], ['Customer Portal' => 'member', 'Mobile App' => 'member', 'Marketing Website' => 'member']],
        'sofia.r' => ['Sofia Rossi', [], ['Mobile App' => 'admin', 'Marketing Website' => 'member']],
        'liam.oneil' => ['Liam O\'Neil', [], ['Billing Service' => 'member', 'Mobile App' => 'member']],
        'yuki.t' => ['Yuki Tanaka', [], ['Billing Service' => 'manager', 'Customer Portal' => 'member']],
        'noah.b' => ['Noah Bennett', [], ['Legacy Intranet' => 'member'], false], // deactivated account
    ];

    /** name => [key, description, archived?, owner username] */
    private const PROJECTS = [
        'Customer Portal' => ['PORTAL', 'The customer-facing web app: login, dashboard, invoices and account settings.', false, 'amina.k'],
        'Mobile App' => ['MOB', 'iOS and Android apps. Release train every two weeks.', false, 'sofia.r'],
        'Billing Service' => ['BILL', 'Invoicing, payments, refunds and the webhooks other systems rely on.', false, 'priya.s'],
        'Marketing Website' => ['WEB', 'Public marketing site and landing pages.', false, 'demo.owner'],
        'RBAC Demo Project' => ['RBAC', 'Sandbox for exercising project roles (admin / manager / member).', false, 'demo.owner'],
        'Legacy Intranet' => ['LEG', 'Retired in favour of the Customer Portal. Kept read-only for reference.', true, 'diego.m'],
    ];

    private const CATEGORIES = [
        'Bug' => '#ef4444',
        'Feature Request' => '#6366f1',
        'Documentation' => '#22c55e',
        'Performance' => '#f59e0b',
        'Security' => '#dc2626',
        'UX / Design' => '#a855f7',
        'Tech Debt' => '#64748b',
    ];

    /**
     * One row per issue. Times are relative: `age` = days since it was reported,
     * `due` = days from now (negative = overdue), `comments` = [author, text, hours after reported].
     * `bumped` = the priority it was raised from (adds a priority-change activity).
     * `related` = summary of another issue in the same project to link to.
     * `notified` = the due-soon reminder already fired.
     *
     * @var list<array<string, mixed>>
     */
    private const ISSUES = [
        // ---------------------------------------------------------------- Customer Portal
        [
            'project' => 'Customer Portal', 'category' => 'Bug', 'reporter' => 'tom.w', 'assigned' => 'priya.s',
            'status' => 'assigned', 'priority' => 'high', 'severity' => 'major', 'age' => 12, 'due' => 2, 'bumped' => 'normal',
            'summary' => 'Session expires mid-checkout and the cart is lost',
            'description' => "Customers who sit on the payment step for ~15 minutes get bounced to the login page and their cart is empty afterwards.\nSupport has 14 tickets about this since the last release.",
            'steps' => "1. Add any plan to the cart\n2. Go to the payment step and wait 15 minutes\n3. Click \"Pay now\"",
            'environment' => 'Chrome 126 / macOS 14',
            'comments' => [
                ['priya.s', 'Reproduced. The refresh-token call races with the cart sync request, so the second one is sent with a stale token.', 20],
                ['amina.k', '@priya.s can we get this into this sprint? Support is feeling it.', 26],
                ['priya.s', 'Fix is up for review - it serializes token refreshes behind a mutex. @tom.w could you retest on your setup once it is deployed?', 70],
            ],
        ],
        [
            'project' => 'Customer Portal', 'category' => 'Bug', 'reporter' => 'diego.m', 'assigned' => 'tom.w',
            'status' => 'closed', 'priority' => 'urgent', 'severity' => 'critical', 'age' => 31, 'due' => -22,
            'summary' => 'Password reset links 404 behind the CDN',
            'description' => 'Reset links work on staging but return a 404 in production. The CDN strips the token path segment.',
            'steps' => null, 'environment' => 'Production',
            'related' => 'Rate-limit the public password reset endpoint',
            'comments' => [
                ['tom.w', 'Found it: the CDN rule normalises paths with a trailing slash. Added an exception for /reset-password/*.', 5],
                ['diego.m', 'Confirmed fixed in production, thanks. Closing.', 30],
            ],
        ],
        [
            'project' => 'Customer Portal', 'category' => 'Performance', 'reporter' => 'yuki.t', 'assigned' => 'diego.m',
            'status' => 'confirmed', 'priority' => 'high', 'severity' => 'major', 'age' => 9, 'due' => -1,
            'summary' => 'Dashboard takes 8 s to load for accounts with 5k+ invoices',
            'description' => "The invoice summary widget loads every invoice and aggregates in PHP.\nAccounts with more than ~5,000 invoices wait 8+ seconds for the dashboard.",
            'steps' => 'Log in as any account from the "large accounts" fixture set and open the dashboard.',
            'environment' => 'Production, Chrome 126',
            'comments' => [
                ['diego.m', 'The query is doing a full scan. We can push the aggregation into SQL and cache it for a minute.', 12],
                ['yuki.t', '@amina.k two of our biggest customers hit this daily - worth prioritising before the quarter-end rush.', 40],
            ],
        ],
        [
            'project' => 'Customer Portal', 'category' => 'Feature Request', 'reporter' => 'amina.k', 'assigned' => null,
            'status' => 'accepted', 'priority' => 'normal', 'severity' => 'minor', 'age' => 18, 'due' => 14,
            'summary' => 'Export invoice history as CSV',
            'description' => 'Finance teams want to download the full invoice history as a CSV for their own reconciliation.',
            'steps' => null, 'environment' => null,
            'comments' => [['diego.m', 'Accepted. Needs to stream the file - some accounts have 50k+ rows.', 8]],
        ],
        [
            'project' => 'Customer Portal', 'category' => 'UX / Design', 'reporter' => 'tom.w', 'assigned' => null,
            'status' => 'new', 'priority' => 'normal', 'severity' => 'minor', 'age' => 2, 'due' => null,
            'summary' => 'Form errors are announced twice by screen readers',
            'description' => 'With VoiceOver and NVDA each validation error is read out twice - once from the live region and once from the field itself.',
            'steps' => null, 'environment' => 'VoiceOver / Safari, NVDA / Firefox',
            'comments' => [],
        ],
        [
            'project' => 'Customer Portal', 'category' => 'Security', 'reporter' => 'amina.k', 'assigned' => 'diego.m',
            'status' => 'processed', 'priority' => 'high', 'severity' => 'major', 'age' => 24, 'due' => -6,
            'summary' => 'Rate-limit the public password reset endpoint',
            'description' => 'The reset request endpoint can be hammered to enumerate accounts or flood a mailbox. Add per-IP and per-account limits.',
            'steps' => null, 'environment' => null,
            'comments' => [
                ['diego.m', 'Sliding window limiter added: 5/hour per account, 30/hour per IP. Ready for review.', 60],
                ['amina.k', 'Looks good. @priya.s can you double-check the error copy before we close this?', 75],
            ],
        ],
        [
            'project' => 'Customer Portal', 'category' => 'Documentation', 'reporter' => 'yuki.t', 'assigned' => 'tom.w',
            'status' => 'new', 'priority' => 'low', 'severity' => 'trivial', 'age' => 6, 'due' => null,
            'summary' => 'API docs are missing the pagination parameters',
            'description' => 'The /issues and /projects endpoints accept page and itemsPerPage, but the published API docs do not mention them.',
            'steps' => null, 'environment' => null,
            'comments' => [],
        ],
        [
            'project' => 'Customer Portal', 'category' => 'Tech Debt', 'reporter' => 'priya.s', 'assigned' => 'tom.w',
            'status' => 'accepted', 'priority' => 'low', 'severity' => 'minor', 'age' => 40, 'due' => 30,
            'summary' => 'Replace deprecated moment.js with date-fns',
            'description' => 'moment.js is in maintenance mode and is the single biggest dependency in the portal bundle (~70 kB gzipped).',
            'steps' => null, 'environment' => null,
            'comments' => [['tom.w', 'I can do this incrementally, one module at a time, behind the existing date helpers.', 30]],
        ],
        [
            'project' => 'Customer Portal', 'category' => 'Bug', 'reporter' => 'tom.w', 'assigned' => 'priya.s',
            'status' => 'assigned', 'priority' => 'normal', 'severity' => 'minor', 'age' => 5, 'due' => 0.4,
            'summary' => 'Avatar upload silently fails above 5 MB',
            'description' => 'Uploading a profile picture larger than 5 MB shows no error - the spinner just stops and the old avatar stays.',
            'steps' => "1. Open Account settings\n2. Choose a 6 MB JPEG as your avatar\n3. Click Save",
            'environment' => 'Firefox 127 / Windows 11',
            'comments' => [['priya.s', 'The server rejects it (413) but the client swallows the error. I will surface it and also downscale large images client-side.', 22]],
        ],

        // ---------------------------------------------------------------- Mobile App
        [
            'project' => 'Mobile App', 'category' => 'Bug', 'reporter' => 'liam.oneil', 'assigned' => 'sofia.r',
            'status' => 'assigned', 'priority' => 'immediate', 'severity' => 'blocker', 'age' => 3, 'due' => 0.8, 'notified' => true, 'bumped' => 'high',
            'summary' => 'App crashes on launch on Android 12 with forced dark mode',
            'description' => "After the 4.2 update the app crashes immediately on launch for Android 12 devices that have 'Force dark' enabled.\nCrash-free sessions dropped from 99.6% to 91%.",
            'steps' => "1. On Android 12 enable Developer options > Override force-dark\n2. Launch the app",
            'environment' => 'Android 12 (Pixel 5, Galaxy S21), app 4.2.0',
            'comments' => [
                ['sofia.r', 'Stack trace points at the splash theme inflating a color from a night-only resource. Hotfix branch is up.', 3],
                ['amina.k', '@sofia.r this is blocking the 4.2.1 release - please ping me the moment the build is on TestFlight/internal track.', 9],
                ['liam.oneil', 'I can verify on both devices as soon as there is a build.', 12],
            ],
        ],
        [
            'project' => 'Mobile App', 'category' => 'Bug', 'reporter' => 'tom.w', 'assigned' => 'liam.oneil',
            'status' => 'confirmed', 'priority' => 'high', 'severity' => 'major', 'age' => 8, 'due' => 6,
            'summary' => 'Push notifications arrive twice on iOS 17',
            'description' => 'Every push shows up twice on iOS 17 devices. iOS 16 and Android are unaffected.',
            'steps' => null, 'environment' => 'iOS 17.4, app 4.1.3',
            'comments' => [['liam.oneil', 'Looks like we register the device token twice after the notification-permission prompt. Reproducible.', 15]],
        ],
        [
            'project' => 'Mobile App', 'category' => 'Feature Request', 'reporter' => 'sofia.r', 'assigned' => null,
            'status' => 'accepted', 'priority' => 'normal', 'severity' => 'major', 'age' => 21, 'due' => 21,
            'summary' => 'Biometric login (Face ID / fingerprint)',
            'description' => 'Let users unlock the app with Face ID or a fingerprint after the first password login. Most competitor apps have this.',
            'steps' => null, 'environment' => null,
            'comments' => [
                ['amina.k', 'Accepted for the next quarter. Needs a security review of how we store the refresh token.', 6],
                ['sofia.r', 'I will write up the keychain/keystore approach and share it.', 20],
            ],
        ],
        [
            'project' => 'Mobile App', 'category' => 'Performance', 'reporter' => 'liam.oneil', 'assigned' => 'tom.w',
            'status' => 'assigned', 'priority' => 'normal', 'severity' => 'major', 'age' => 14, 'due' => 9,
            'summary' => 'Image gallery scroll stutters on mid-range devices',
            'description' => 'Scrolling the attachment gallery drops to ~20 fps on devices with 3 GB of RAM because full-size images are decoded on the main thread.',
            'steps' => null, 'environment' => 'Galaxy A32, Redmi Note 10',
            'comments' => [['tom.w', 'Switching to thumbnails + lazy decoding. Will measure before/after with the profiler.', 18]],
        ],
        [
            'project' => 'Mobile App', 'category' => 'UX / Design', 'reporter' => 'sofia.r', 'assigned' => null,
            'status' => 'new', 'priority' => 'low', 'severity' => 'minor', 'age' => 1, 'due' => null,
            'summary' => 'Bottom navigation labels are truncated in German',
            'description' => '"Benachrichtigungen" does not fit under the bell icon and is cut to "Benachrichtig...".',
            'steps' => null, 'environment' => 'Any device, language set to German',
            'comments' => [],
        ],
        [
            'project' => 'Mobile App', 'category' => 'Bug', 'reporter' => 'liam.oneil', 'assigned' => 'sofia.r',
            'status' => 'closed', 'priority' => 'normal', 'severity' => 'minor', 'age' => 27, 'due' => -15,
            'summary' => 'Wrong currency symbol on the order summary',
            'description' => 'Orders placed in GBP show a $ on the summary screen, although the invoice itself is correct.',
            'steps' => null, 'environment' => 'App 4.0.x',
            'comments' => [['sofia.r', 'Locale was being read from the device instead of the account. Fixed in 4.1.0.', 10]],
        ],
        [
            'project' => 'Mobile App', 'category' => 'Security', 'reporter' => 'amina.k', 'assigned' => 'sofia.r',
            'status' => 'confirmed', 'priority' => 'urgent', 'severity' => 'critical', 'age' => 4, 'due' => 3, 'visibility' => 'private',
            'summary' => 'API token stored in plaintext in app preferences',
            'description' => "Found during the security review: the long-lived API token is saved unencrypted in the app's preferences file, readable on rooted devices and in backups.\nPrivate until a fix ships.",
            'steps' => null, 'environment' => 'Android, all versions',
            'comments' => [
                ['sofia.r', 'Moving it to the Keystore-backed encrypted store and rotating existing tokens on next login.', 7],
                ['amina.k', 'Please keep the details out of the release notes until 4.2.1 has rolled out to 90%.', 9],
            ],
        ],

        // ---------------------------------------------------------------- Billing Service
        [
            'project' => 'Billing Service', 'category' => 'Bug', 'reporter' => 'yuki.t', 'assigned' => 'priya.s',
            'status' => 'assigned', 'priority' => 'urgent', 'severity' => 'critical', 'age' => 7, 'due' => 1, 'bumped' => 'high',
            'summary' => 'Duplicate invoice generated when a failed payment is retried',
            'description' => "When the payment provider times out and the retry job runs, we sometimes end up with two invoices for the same billing period.\n6 affected customers so far; finance is reconciling manually.",
            'steps' => null, 'environment' => 'Production',
            'related' => 'Refund webhook sometimes arrives before the charge event',
            'comments' => [
                ['priya.s', 'The retry job is not idempotent - it creates the invoice before checking for an existing one. Adding a unique key on (account, period).', 14],
                ['yuki.t', '@priya.s thanks. Finance asked for the list of affected accounts - I will export it from the logs.', 20],
            ],
        ],
        [
            'project' => 'Billing Service', 'category' => 'Bug', 'reporter' => 'priya.s', 'assigned' => 'liam.oneil',
            'status' => 'confirmed', 'priority' => 'high', 'severity' => 'major', 'age' => 10, 'due' => 5,
            'summary' => 'Tax rounding is off by one cent on multi-line invoices',
            'description' => 'Tax is rounded per line instead of per invoice, so invoices with many lines can differ by a cent from what the tax authority expects.',
            'steps' => null, 'environment' => null,
            'comments' => [['liam.oneil', 'Confirmed with a 12-line example. We need to round once on the invoice total.', 16]],
        ],
        [
            'project' => 'Billing Service', 'category' => 'Feature Request', 'reporter' => 'yuki.t', 'assigned' => null,
            'status' => 'accepted', 'priority' => 'normal', 'severity' => 'major', 'age' => 33, 'due' => 45,
            'summary' => 'Support SEPA direct debit',
            'description' => 'Several EU customers want to pay by SEPA direct debit instead of cards. Needs mandate handling and a new webhook flow.',
            'steps' => null, 'environment' => null,
            'comments' => [['priya.s', 'Accepted. Needs a design doc for mandates and pre-notification emails first.', 12]],
        ],
        [
            'project' => 'Billing Service', 'category' => 'Tech Debt', 'reporter' => 'priya.s', 'assigned' => 'diego.m',
            'status' => 'accepted', 'priority' => 'low', 'severity' => 'minor', 'age' => 50, 'due' => null,
            'summary' => 'Migrate the remaining cron jobs to the queue worker',
            'description' => 'Three legacy cron jobs still run on a single server with no retries or alerting. Move them to the queue worker.',
            'steps' => null, 'environment' => null,
            'comments' => [],
        ],
        [
            'project' => 'Billing Service', 'category' => 'Documentation', 'reporter' => 'diego.m', 'assigned' => 'liam.oneil',
            'status' => 'closed', 'priority' => 'low', 'severity' => 'trivial', 'age' => 36, 'due' => -20,
            'summary' => 'Document the webhook retry policy',
            'description' => 'Integrators keep asking how often and for how long we retry failed webhooks.',
            'steps' => null, 'environment' => null,
            'comments' => [['liam.oneil', 'Published in the developer docs under Webhooks > Delivery & retries.', 20]],
        ],
        [
            'project' => 'Billing Service', 'category' => 'Bug', 'reporter' => 'priya.s', 'assigned' => 'yuki.t',
            'status' => 'processed', 'priority' => 'high', 'severity' => 'major', 'age' => 16, 'due' => -2,
            'summary' => 'Refund webhook sometimes arrives before the charge event',
            'description' => 'Consumers occasionally receive refund.created before charge.succeeded for the same payment and reject it as unknown.',
            'steps' => null, 'environment' => 'Production',
            'comments' => [
                ['yuki.t', 'We now order events per payment id. Deployed to staging, watching for a few days.', 40],
                ['priya.s', 'Nice. @yuki.t ping me when it has been clean for a week and I will close it.', 55],
            ],
        ],

        // ---------------------------------------------------------------- Marketing Website / RBAC (kept from the original seed)
        [
            'project' => 'Marketing Website', 'category' => 'Bug', 'reporter' => 'demo.owner', 'assigned' => 'demo.owner',
            'status' => 'new', 'priority' => 'urgent', 'severity' => 'critical', 'age' => 1, 'due' => 1,
            'summary' => 'Homepage hero image broken on Safari',
            'description' => 'The homepage hero image fails to load on Safari 17, leaving a broken-image icon above the fold.',
            'steps' => 'Open the homepage in Safari 17 on macOS.', 'environment' => 'Safari 17 / macOS',
            'comments' => [],
        ],
        [
            'project' => 'Marketing Website', 'category' => 'UX / Design', 'reporter' => 'tom.w', 'assigned' => 'sofia.r',
            'status' => 'assigned', 'priority' => 'normal', 'severity' => 'minor', 'age' => 5, 'due' => 7,
            'summary' => 'Cookie banner covers the footer links on mobile',
            'description' => 'On phones the cookie banner sits on top of the footer, so the privacy-policy and terms links cannot be tapped until it is dismissed.',
            'steps' => null, 'environment' => 'iPhone SE, Pixel 6',
            'comments' => [['sofia.r', 'Will make the banner dismissible by scrolling and add bottom padding for it.', 11]],
        ],
        [
            'project' => 'RBAC Demo Project', 'category' => 'Bug', 'reporter' => 'demo.member', 'assigned' => 'demo.manager',
            'status' => 'new', 'priority' => 'high', 'severity' => 'major', 'age' => 4, 'due' => null,
            'summary' => 'Login button unresponsive on mobile',
            'description' => "Tapping the login button on small screens does nothing the first time; a second tap works.\nSeen on iOS Safari and Android Chrome.",
            'steps' => 'On iOS Safari and Android Chrome, tap "Sign in" on the login page.', 'environment' => null,
            'comments' => [['demo.manager', 'Reproduced on iOS Safari, investigating.', 5]],
        ],
        [
            'project' => 'RBAC Demo Project', 'category' => 'Feature Request', 'reporter' => 'demo.manager', 'assigned' => 'demo.member',
            'status' => 'accepted', 'priority' => 'normal', 'severity' => 'minor', 'age' => 10, 'due' => null,
            'summary' => 'Add dark mode toggle to settings',
            'description' => 'Several users asked for a manual dark mode toggle instead of following the OS preference only.',
            'steps' => null, 'environment' => null,
            'comments' => [['demo.owner', 'Approved, please proceed with implementation.', 9]],
        ],
        [
            'project' => 'RBAC Demo Project', 'category' => 'Documentation', 'reporter' => 'demo.owner', 'assigned' => null,
            'status' => 'processed', 'priority' => 'low', 'severity' => 'trivial', 'age' => 15, 'due' => null,
            'summary' => 'Update onboarding docs',
            'description' => 'The onboarding guide still references the old project creation flow.',
            'steps' => null, 'environment' => null,
            'comments' => [],
        ],

        // ---------------------------------------------------------------- Legacy Intranet (archived project)
        [
            'project' => 'Legacy Intranet', 'category' => 'Bug', 'reporter' => 'noah.b', 'assigned' => 'diego.m',
            'status' => 'closed', 'priority' => 'low', 'severity' => 'minor', 'age' => 95, 'due' => -80,
            'summary' => 'Intranet search returns pages that were deleted',
            'description' => 'The search index is never purged, so deleted wiki pages keep showing up in results and lead to 404s.',
            'steps' => null, 'environment' => null,
            'comments' => [['diego.m', 'Won\'t fix further - the intranet is being retired. Closing.', 30]],
        ],
        [
            'project' => 'Legacy Intranet', 'category' => 'Tech Debt', 'reporter' => 'diego.m', 'assigned' => 'noah.b',
            'status' => 'closed', 'priority' => 'normal', 'severity' => 'minor', 'age' => 120, 'due' => -100,
            'summary' => 'Decommission the PHP 7.4 intranet server',
            'description' => 'The intranet still runs on an unsupported PHP version. Migrate users to the Customer Portal and shut the server down.',
            'steps' => null, 'environment' => null,
            'comments' => [['noah.b', 'Server switched off and DNS pointed at the portal. Done.', 48]],
        ],
    ];

    public function __construct(
        private EntityManagerInterface $em,
        private UserPasswordHasherInterface $passwordHasher,
        #[Autowire('%kernel.environment%')] private string $environment,
        #[Autowire('%env(bool:DEMO_MODE)%')] private bool $demoMode,
        #[Autowire('%app.uploads_dir%')] private string $uploadsDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('reset', null, InputOption::VALUE_NONE, 'Delete everything this seeder creates (its users, projects, issues, comments, activity, notifications) before seeding again')
            ->addOption('wipe-all', null, InputOption::VALUE_NONE, 'Delete ALL accounts, projects, issues and uploaded files, then seed again (only with DEMO_MODE=1; for a public demo site)')
            ->addOption('yes', 'y', InputOption::VALUE_NONE, 'Do not ask for confirmation (for scheduled runs)')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if ($this->environment === 'prod' && !$this->demoMode) {
            $io->error('Refusing to seed demo data in the prod environment. On a public demo site only, set DEMO_MODE=1.');

            return Command::FAILURE;
        }

        $assumeYes = (bool) $input->getOption('yes');

        if ($input->getOption('wipe-all')) {
            if (!$this->demoMode) {
                $io->error('--wipe-all deletes every account, project and issue, so it only runs when DEMO_MODE=1 is set. Nothing was deleted.');

                return Command::FAILURE;
            }
            if (!$assumeYes && !$io->confirm('This deletes ALL accounts, projects, issues, comments, notifications and uploaded files. Continue?', false)) {
                $io->warning('Aborted, nothing was deleted.');

                return Command::SUCCESS;
            }
            $this->wipeAll($io);
        } elseif ($input->getOption('reset')) {
            if (!$assumeYes && !$io->confirm('This deletes the seeded users, projects and all their issues, comments, activity and notifications. Continue?', false)) {
                $io->warning('Aborted, nothing was deleted.');

                return Command::SUCCESS;
            }
            $this->reset($io);
        }

        $categories = $this->seedCategories($io);
        $users = $this->seedUsers($io);
        $projects = $this->seedProjects($io, $users);
        $this->em->flush(); // users and projects need ids before memberships can be looked up
        $this->seedMemberships($users, $projects);
        $this->em->flush();

        $stats = $this->seedIssues($io, $projects, $categories, $users);
        $this->em->flush();

        $io->success(sprintf(
            'Demo workspace is ready: %d new issue(s), %d comment(s), %d activity entries, %d notification(s).',
            $stats['issues'], $stats['comments'], $stats['activities'], $stats['notifications'],
        ));
        $io->writeln(sprintf('Sign in as any of the users above with the password <info>%s</info>.', self::PASSWORD));
        $io->writeln('Tip: run <info>php bin/console app:notify-due-soon</info> to see the due-soon reminders fire for the issues due within 24 h.');

        return Command::SUCCESS;
    }

    // ------------------------------------------------------------------ reset

    /**
     * Empties every table the app owns (accounts people registered, their projects and issues,
     * password-reset requests, ...) and the uploaded files. The migration history and the queue
     * of emails waiting to be sent are not app tables, so they are left alone.
     */
    private function wipeAll(SymfonyStyle $io): void
    {
        $connection = $this->em->getConnection();
        $platform = $connection->getDatabasePlatform();

        $tables = [];
        foreach ($this->em->getMetadataFactory()->getAllMetadata() as $metadata) {
            if (!$metadata->isMappedSuperclass && !$metadata->isEmbeddedClass) {
                $tables[] = $metadata->getQuotedTableName($platform);
            }
        }

        // CASCADE also empties join tables that point at these tables
        $connection->executeStatement('TRUNCATE TABLE '.implode(', ', array_unique($tables)).' RESTART IDENTITY CASCADE');
        $this->em->clear();

        $files = 0;
        foreach ([$this->uploadsDir, $this->uploadsDir.'/avatars'] as $dir) {
            foreach (glob($dir.'/*') ?: [] as $file) {
                if (is_file($file) && @unlink($file)) {
                    ++$files;
                }
            }
        }

        $io->writeln(sprintf('Emptied %d table(s) and removed %d uploaded file(s).', count($tables), $files));
    }

    private function reset(SymfonyStyle $io): void
    {
        $usernames = array_keys(self::USERS);
        $projects = $this->em->getRepository(Project::class)->findBy(['name' => array_keys(self::PROJECTS)]);
        $users = $this->em->getRepository(User::class)->findBy(['username' => $usernames]);

        $this->em->wrapInTransaction(function () use ($projects, $users, $io): void {
            $issues = $projects ? $this->em->getRepository(Issue::class)->findBy(['project' => $projects]) : [];

            // join-table rows first, so issues can be removed in any order
            foreach ($issues as $issue) {
                $issue->getRelations()->clear();
            }
            $this->em->flush();

            if ($issues) {
                foreach ([Notification::class, IssueActivity::class, Attachment::class, Comment::class] as $entity) {
                    $this->em->createQuery(sprintf('DELETE %s e WHERE e.issue IN (:issues)', $entity))->setParameter('issues', $issues)->execute();
                }
            }
            if ($users) {
                $this->em->createQuery('DELETE '.Notification::class.' n WHERE n.recipient IN (:u) OR n.actor IN (:u)')->setParameter('u', $users)->execute();
                $this->em->createQuery('DELETE '.IssueActivity::class.' a WHERE a.actor IN (:u)')->setParameter('u', $users)->execute();
                $this->em->createQuery('DELETE '.Comment::class.' c WHERE c.author IN (:u)')->setParameter('u', $users)->execute();
            }

            foreach ($issues as $issue) {
                $this->em->remove($issue);
            }
            $this->em->flush();

            foreach ($projects as $project) {
                $this->em->remove($project);
            }
            foreach ($users as $user) {
                $this->em->remove($user);
            }
            $this->em->flush();

            // categories the seeder owns, but only if nothing else uses them
            foreach (array_keys(self::CATEGORIES) as $name) {
                $category = $this->em->getRepository(Category::class)->findOneBy(['name' => $name]);
                if ($category && $this->em->getRepository(Issue::class)->count(['category' => $category]) === 0) {
                    $this->em->remove($category);
                }
            }
            $this->em->flush();
        });

        $this->em->clear();
        $io->writeln(sprintf('Removed %d seeded project(s) and %d seeded user(s) with everything attached.', count($projects), count($users)));
    }

    // ------------------------------------------------------------------ categories / users / projects

    /** @return array<string, Category> */
    private function seedCategories(SymfonyStyle $io): array
    {
        $categories = [];
        foreach (self::CATEGORIES as $name => $color) {
            $category = $this->em->getRepository(Category::class)->findOneBy(['name' => $name]);
            if (!$category) {
                $category = (new Category())->setName($name)->setColor($color);
                $this->em->persist($category);
                $io->writeln(sprintf('Created category "%s".', $name));
            }
            $categories[$name] = $category;
        }

        return $categories;
    }

    /** @return array<string, User> */
    private function seedUsers(SymfonyStyle $io): array
    {
        $users = [];
        $rows = [];
        foreach (self::USERS as $username => $row) {
            [$displayName, $roles, $projectRoles] = $row;
            $active = $row[3] ?? true;
            $user = $this->em->getRepository(User::class)->findOneBy(['username' => $username]);
            $created = !$user;
            if (!$user) {
                $user = (new User())->setUsername($username)->setRoles($roles)->setCreatedAt(new \DateTime('-75 days'));
                $user->setPassword($this->passwordHasher->hashPassword($user, self::PASSWORD));
                $this->em->persist($user);
            }
            // fill in profile details on users that predate them, without overwriting edits
            $user->getDisplayName() ?: $user->setDisplayName($displayName);
            $user->getEmail() ?: $user->setEmail(str_replace(['.', '_'], '-', $username).'@example.test');
            if ($created) {
                $user->setActive($active);
            }
            $users[$username] = $user;

            $rows[] = [
                $username,
                $displayName.($active ? '' : ' (deactivated)'),
                $roles ? implode(', ', $roles) : '-',
                $projectRoles ? implode(', ', array_map(static fn ($p, $r) => "$p: $r", array_keys($projectRoles), $projectRoles)) : '-',
            ];
        }
        $io->table(['Username', 'Name', 'Global role', 'Project roles'], $rows);

        return $users;
    }

    /**
     * @param array<string, User> $users
     *
     * @return array<string, Project>
     */
    private function seedProjects(SymfonyStyle $io, array $users): array
    {
        $projects = [];
        foreach (self::PROJECTS as $name => [$key, $description, $archived, $owner]) {
            $project = $this->em->getRepository(Project::class)->findOneBy(['name' => $name]);
            if (!$project) {
                $project = (new Project())->setName($name)->setDescription($description)->setArchived($archived)->setOwner($users[$owner])->setCreatedAt(new \DateTime('-70 days'));
                $this->em->persist($project);
                $io->writeln(sprintf('Created project "%s".', $name));
            }
            $project->getKey() ?: $project->setKey($key);
            $project->getDescription() ?: $project->setDescription($description);
            $projects[$name] = $project;
        }

        return $projects;
    }

    /**
     * @param array<string, User>    $users
     * @param array<string, Project> $projects
     */
    private function seedMemberships(array $users, array $projects): void
    {
        foreach (self::USERS as $username => [, , $projectRoles]) {
            foreach ($projectRoles as $projectName => $role) {
                $membership = $this->em->getRepository(ProjectMember::class)->findOneBy(['project' => $projects[$projectName], 'user' => $users[$username]]);
                if (!$membership) {
                    $membership = (new ProjectMember())->setProject($projects[$projectName])->setUser($users[$username])->setAddedAt(new \DateTime('-70 days'));
                    $this->em->persist($membership);
                }
                $membership->setRole($role);
            }
        }
    }

    // ------------------------------------------------------------------ issues

    /**
     * @param array<string, Project>  $projects
     * @param array<string, Category> $categories
     * @param array<string, User>     $users
     *
     * @return array{issues: int, comments: int, activities: int, notifications: int}
     */
    private function seedIssues(SymfonyStyle $io, array $projects, array $categories, array $users): array
    {
        $stats = ['issues' => 0, 'comments' => 0, 'activities' => 0, 'notifications' => 0];
        $now = new \DateTimeImmutable();
        $bySummary = [];

        foreach (self::ISSUES as $spec) {
            $project = $projects[$spec['project']];

            $issue = $this->em->getRepository(Issue::class)->findOneBy(['project' => $project, 'summary' => $spec['summary']]);
            $bySummary[$spec['project'].'|'.$spec['summary']] = $issue;
            if ($issue) {
                continue; // already seeded - leave it (and anything people did to it) alone
            }

            $issue = $this->buildIssue($spec, $project, $categories, $users, $now);
            $this->em->persist($issue);
            $bySummary[$spec['project'].'|'.$spec['summary']] = $issue;
            ++$stats['issues'];

            $this->seedActivity($issue, $spec, $users, $now, $stats);
            $this->seedComments($issue, $spec, $users, $now, $stats);
            $this->seedDueSoonNotification($issue, $spec, $now, $stats);
        }

        // links between related issues (same project)
        foreach (self::ISSUES as $spec) {
            if (!isset($spec['related'])) {
                continue;
            }
            $a = $bySummary[$spec['project'].'|'.$spec['summary']] ?? null;
            $b = $bySummary[$spec['project'].'|'.$spec['related']] ?? null;
            if ($a && $b && !$a->getRelations()->contains($b)) {
                $a->addRelation($b);
            }
        }

        $io->writeln(sprintf('Seeded %d issue(s).', $stats['issues']));

        return $stats;
    }

    /**
     * @param array<string, mixed>    $spec
     * @param array<string, Category> $categories
     * @param array<string, User>     $users
     */
    private function buildIssue(array $spec, Project $project, array $categories, array $users, \DateTimeImmutable $now): Issue
    {
        $createdAt = $this->reportedAt($spec, $now);
        $statusIndex = array_search($spec['status'], Issue::STATUSES, true);
        $dueDate = isset($spec['due']) ? $now->modify(sprintf('%+d minutes', (int) round($spec['due'] * 1440))) : null;

        $issue = (new Issue())
            ->setProject($project)
            ->setCategory($categories[$spec['category']])
            ->setReporter($users[$spec['reporter']])
            ->setAssigned($spec['assigned'] ? $users[$spec['assigned']] : null)
            ->setVisibility($spec['visibility'] ?? 'public')
            ->setStatus($spec['status'])
            ->setPriority($spec['priority'])
            ->setSeverity($spec['severity'])
            ->setSummary($spec['summary'])
            ->setDescription($spec['description'])
            ->setStepsToReproduce($spec['steps'])
            ->setEnvironment($spec['environment'] ?? null)
            ->setSubmittedAt(\DateTime::createFromImmutable($createdAt))
            ->setUpdatedAt(\DateTime::createFromImmutable($createdAt))
            ->setDueDate($dueDate ? \DateTime::createFromImmutable($dueDate) : null);

        if ($statusIndex >= array_search('processed', Issue::STATUSES, true)) {
            // resolved around three quarters of the way through its life
            $issue->setResolvedAt(\DateTime::createFromImmutable($this->between($createdAt, $now, 0.75)));
        }
        if (!empty($spec['notified'])) {
            $issue->setDueSoonNotifiedAt(\DateTime::createFromImmutable($this->between($createdAt, $now, 0.9)));
        }

        return $issue;
    }

    /**
     * The status/priority/assignee history that explains how the issue got to its current state.
     *
     * @param array<string, mixed> $spec
     * @param array<string, User>  $users
     * @param array<string, int>   $stats
     */
    private function seedActivity(Issue $issue, array $spec, array $users, \DateTimeImmutable $now, array &$stats): void
    {
        $createdAt = $this->reportedAt($spec, $now);
        $actor = $this->staffMember($spec, $users);
        $assigneeName = $spec['assigned'];

        $log = [];
        if ($assigneeName) {
            $log[] = [IssueActivity::FIELD_ASSIGNED, null, $assigneeName, $actor, 0.04];
            $this->notify($issue, $users[$assigneeName], Notification::TYPE_ASSIGNED, $actor, null, null, $this->between($createdAt, $now, 0.04), $now, $stats);
        }
        if (isset($spec['bumped'])) {
            $log[] = [IssueActivity::FIELD_PRIORITY, $spec['bumped'], $spec['priority'], $actor, 0.12];
        }

        $path = array_slice(Issue::STATUSES, 0, array_search($spec['status'], Issue::STATUSES, true) + 1);
        for ($i = 1, $n = count($path) - 1; $i <= $n; ++$i) {
            $log[] = [IssueActivity::FIELD_STATUS, $path[$i - 1], $path[$i], $i === $n && $assigneeName && $path[$i] === 'processed' ? $users[$assigneeName] : $actor, 0.2 + 0.6 * ($i / max(1, $n))];
        }

        usort($log, static fn ($a, $b) => $a[4] <=> $b[4]);
        $last = $createdAt;
        foreach ($log as [$field, $old, $new, $by, $fraction]) {
            $when = $this->between($createdAt, $now, $fraction);
            $this->em->persist((new IssueActivity())
                ->setIssue($issue)
                ->setActor($by)
                ->setActorUsername($by->getUsername())
                ->setField($field)
                ->setOldValue($old)
                ->setNewValue($new)
                ->setCreatedAt(\DateTime::createFromImmutable($when)));
            ++$stats['activities'];
            $last = max($last, $when);
        }

        $issue->setUpdatedAt(\DateTime::createFromImmutable($last));
    }

    /**
     * @param array<string, mixed> $spec
     * @param array<string, User>  $users
     * @param array<string, int>   $stats
     */
    private function seedComments(Issue $issue, array $spec, array $users, \DateTimeImmutable $now, array &$stats): void
    {
        $createdAt = $this->reportedAt($spec, $now);
        $latest = $issue->getUpdatedAt();

        foreach ($spec['comments'] as [$authorName, $text, $hoursAfter]) {
            $when = $createdAt->modify(sprintf('+%d hours', $hoursAfter));
            if ($when > $now) {
                $when = $now->modify('-1 hour');
            }
            $author = $users[$authorName];

            $comment = (new Comment())->setIssue($issue)->setAuthor($author)->setContent($text)->setCreatedAt(\DateTime::createFromImmutable($when));
            $this->em->persist($comment);
            ++$stats['comments'];
            if ($when > $latest) {
                $latest = \DateTime::createFromImmutable($when);
            }

            // same rules as IssueController: @mentions first, then the reporter / assignee
            $notified = [$author->getUsername() => true];
            preg_match_all('/@([a-zA-Z0-9_.\-]{3,180})/', $text, $m);
            foreach (array_unique($m[1]) as $mention) {
                $mention = rtrim($mention, '.');
                if (isset($users[$mention]) && !isset($notified[$mention])) {
                    $this->notify($issue, $users[$mention], Notification::TYPE_MENTIONED, $author, $comment, $text, $when, $now, $stats);
                    $notified[$mention] = true;
                }
            }
            foreach ([$spec['reporter'], $spec['assigned']] as $participant) {
                if ($participant && !isset($notified[$participant])) {
                    $this->notify($issue, $users[$participant], Notification::TYPE_COMMENTED, $author, $comment, $text, $when, $now, $stats);
                    $notified[$participant] = true;
                }
            }
        }

        $issue->setUpdatedAt($latest);
    }

    /**
     * Issues the due-soon command has already reminded about get the matching notification;
     * the others (due within 24 h but `notified` false) are left for the command to pick up.
     *
     * @param array<string, mixed> $spec
     * @param array<string, int>   $stats
     */
    private function seedDueSoonNotification(Issue $issue, array $spec, \DateTimeImmutable $now, array &$stats): void
    {
        if (empty($spec['notified'])) {
            return;
        }
        $recipient = $issue->getAssigned() ?? $issue->getReporter();
        $this->notify($issue, $recipient, Notification::TYPE_DUE_SOON, null, null, null, $issue->getDueSoonNotifiedAt() instanceof \DateTimeInterface ? \DateTimeImmutable::createFromInterface($issue->getDueSoonNotifiedAt()) : $now, $now, $stats);
    }

    // ------------------------------------------------------------------ helpers

    /**
     * @param array<string, int> $stats
     */
    private function notify(Issue $issue, User $recipient, string $type, ?User $actor, ?Comment $comment, ?string $text, \DateTimeImmutable $when, \DateTimeImmutable $now, array &$stats): void
    {
        $this->em->persist((new Notification())
            ->setRecipient($recipient)
            ->setType($type)
            ->setIssue($issue)
            ->setComment($comment)
            ->setActor($actor)
            ->setActorUsername($actor?->getUsername())
            ->setExcerpt($text !== null ? NotificationService::excerpt($text) : null)
            // anything older than a week has been looked at; recent ones stay unread
            ->setRead($when < $now->modify('-7 days'))
            ->setCreatedAt(\DateTime::createFromImmutable($when)));
        ++$stats['notifications'];
    }

    /** A manager/admin on the issue's project (falls back to the reporter) - the person who triages it. */
    private function staffMember(array $spec, array $users): User
    {
        foreach (self::USERS as $username => [, , $projectRoles]) {
            if (in_array($projectRoles[$spec['project']] ?? null, [ProjectMember::ROLE_ADMIN, ProjectMember::ROLE_MANAGER], true)) {
                return $users[$username];
            }
        }

        return $users[$spec['reporter']];
    }

    /** Deterministic "N days ago" with a stable time-of-day, so re-seeding on another day looks the same. */
    private function reportedAt(array $spec, \DateTimeImmutable $now): \DateTimeImmutable
    {
        $hour = 8 + (crc32($spec['summary']) % 9); // 08:00 - 16:00

        return $now->modify(sprintf('-%d days', $spec['age']))->setTime($hour, crc32($spec['summary']) % 60);
    }

    /** The moment `$fraction` of the way from $from to $to. */
    private function between(\DateTimeImmutable $from, \DateTimeImmutable $to, float $fraction): \DateTimeImmutable
    {
        $span = max(0, $to->getTimestamp() - $from->getTimestamp());

        return $from->setTimestamp($from->getTimestamp() + (int) round($span * $fraction));
    }
}
