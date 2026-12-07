# SERBISYOLINK source code guide

SERBISYOLINK is a service marketplace. The React frontend displays the public website and the role-specific dashboards. The Laravel API owns authentication, permissions, database access, and the rules that govern bookings and payments.

In a Capstone defense, start at the screen the user actually uses. Follow the imported API wrapper to the matching HTTP method and path in the route file. From there, follow the controller, service or policy, model, and response resource. This order makes the input, changes, and final result visible.

## Repository map

| Location | Responsibility |
| --- | --- |
| [frontend/index.html](../frontend/index.html), [main.jsx](../frontend/src/main.jsx), [App.jsx](../frontend/src/App.jsx) | Load the SPA, mount React, and connect routing, query caching, session initialization, and the error boundary. |
| [Frontend routes](../frontend/src/routes/index.jsx), [route guards](../frontend/src/routes/ProtectedRoute.jsx), [layouts](../frontend/src/layouts), [sidebar](../frontend/src/components/layout/Sidebar.jsx) | Decide which pages are displayed for each route and role. The sidebar links to those pages. Server authorization remains separate. |
| [Pages](../frontend/src/pages), [shared components](../frontend/src/components) | Implement public discovery, authentication, dashboards, administration, bookings, messaging, notifications, reports, and profile screens. Shared UI covers forms, dialogs, navigation, maps, tables, and document previews. |
| [Frontend API modules](../frontend/src/services/api), [authentication API](../frontend/src/services/auth), [hooks](../frontend/src/hooks), [auth store](../frontend/src/store/authStore.js) | Send credentialed requests, unwrap response bodies, cache server data, and hold signed-in user state. Hooks coordinate session activity, presence, unread counts, and real-time refreshes. |
| [Utilities](../frontend/src/utils), [constants](../frontend/src/constants/index.js), [stylesheet](../frontend/src/index.css) | Supply formatting, booking pin calculations, password validation, PDF output, status labels, and shared design styles. |
| [Laravel entry point](../backend/public/index.php), [bootstrap](../backend/bootstrap/app.php), [API routes](../backend/routes/api.php), [web routes](../backend/routes/web.php), [channels](../backend/routes/channels.php), [console routes](../backend/routes/console.php) | Register the runtime, JSON API, browser entry redirects, private broadcast authorization, and console tasks. React provides the website views. |
| [Controllers](../backend/app/Http/Controllers/Api), [requests](../backend/app/Http/Requests), [middleware](../backend/app/Http/Middleware), [policies](../backend/app/Policies), [resources](../backend/app/Http/Resources) | Connect routes to actions, validate input, enforce account/role and record access, and select JSON response fields. |
| [Services](../backend/app/Services), [support classes](../backend/app/Support), [models](../backend/app/Models), [enums](../backend/app/Enums) | Implement cross-record business rules, reusable guards and helpers, data relationships, and allowed statuses or roles. |
| [Migrations](../backend/database/migrations), [factories](../backend/database/factories), [seeders](../backend/database/seeders) | Define schema history and provide synthetic records for tests and demo data. Start with migrations when checking current tables. |
| [Events](../backend/app/Events), [notifications](../backend/app/Notifications), [mail transport](../backend/app/Mail), [Artisan commands](../backend/app/Console/Commands) | Deliver updates and messages, integrate email delivery, and support administration from the command line. |
| [Backend configuration](../backend/config), [Vite](../frontend/vite.config.js), [Vercel rewrites](../frontend/vercel.json), [Dockerfile](../backend/Dockerfile), [scheduled health check](../.github/workflows/keep-alive.yml) | Define runtime behavior, local and deployed proxying, container startup, and the scheduled request to the backend health route. |
| [Frontend manifest](../frontend/package.json), [backend manifest](../backend/composer.json), [PHPUnit configuration](../backend/phpunit.xml), [frontend tests](../frontend/tests), [backend tests](../backend/tests) | Declare dependencies and scripts. Tests cover frontend behavior, API permissions, database changes, and regressions. Lockfiles pin resolved versions. |
| [Public assets](../frontend/public), [backend public entry files](../backend/public), [setup](../HOW-TO-RUN.md), [deployment notes](deployment/DEPLOYMENT.md), [Apps Script mail relay](google-apps-script/Code.gs) | Hold served assets, startup instructions, and deployment-specific integration details. Generated dependency and build directories are produced by installation or build commands. |

The environment example files describe the keys to configure locally or in hosting. Use the examples and deployment notes for a defense walkthrough. Actual environment values and credentials are machine-specific. JSON manifests and deployment files use strict JSON, so their explanations live in this guide.

## Request and response flow

1. A page validates what it can in the browser, then calls a function in a frontend API module.
2. [The Axios client](../frontend/src/services/api/client.js) sends the request with browser credentials. Before a write, it ensures Sanctum has issued a CSRF cookie. The same-origin proxy is important for both session requests and private file URLs.
3. Laravel matches the method and path in [api.php](../backend/routes/api.php). Middleware checks authentication and scope. Form requests or controller validation check inputs, and record policies apply when an action targets a model.
4. The controller coordinates the work. Business services perform multi-step operations where applicable. Eloquent reads or writes the relationships and tables defined by migrations.
5. A resource selects fields, and [ApiResponse](../backend/app/Support/Api/ApiResponse.php) wraps the result. List responses carry records in the data field and pagination in meta. Frontend queries and mutations refresh the appropriate views.

## Feature walkthroughs

### Registration, sign-in, and recovery

[RegisterPage.jsx](../frontend/src/pages/auth/RegisterPage.jsx) uses React Hook Form and Zod. Provider registration includes agreement acceptance. [Auth API](../frontend/src/services/auth/authApi.js) sends registration or Google sign-in data. [AuthController](../backend/app/Http/Controllers/Api/Auth/AuthController.php), [RegisterRequest](../backend/app/Http/Requests/Auth/RegisterRequest.php), and [AuthService](../backend/app/Services/AuthService.php) validate the role and create the account. Provider profiles store agreement acceptance when applicable. The User model uses Laravel password hashing, and AuthService gives the successful browser session to Sanctum. Google credential verification goes through [GoogleAuthService](../backend/app/Services/GoogleAuthService.php).

[EnforceAccountSession](../backend/app/Http/Middleware/EnforceAccountSession.php) checks active account access, session replacement, and inactivity. The frontend [session-activity hook](../frontend/src/hooks/useSessionActivity.js) reports user activity and clears local state on expiration. [PasswordResetOtpService](../backend/app/Services/PasswordResetOtpService.php) manages the emailed code, hashed challenge, expiring grant, password reset, and database session cleanup.

### Provider onboarding and service discovery

Provider profile and verification screens submit identity and business details through the provider APIs. Required documents include both government-ID sides, a selfie with ID, and proof of address. [Provider document upload](../backend/app/Http/Controllers/Api/Provider/VerificationDocumentController.php) stores the file privately and records review status. [Admin verification](../backend/app/Http/Controllers/Api/Admin/VerificationController.php) reviews individual files and separately approves the provider after the required documents qualify. [FileController](../backend/app/Http/Controllers/Api/FileController.php) serves private uploads through access checks.

Public search, service details, provider profiles, the map, and availability each have routes under the public API. [Public service search](../backend/app/Http/Controllers/Api/Public/ServiceController.php) checks provider eligibility and service publication before applying the selected filters and sorting. [Provider service management](../backend/app/Http/Controllers/Api/Provider/ServiceController.php) owns service creation, editing, publishing, and pausing for the provider’s profile.

### Availability and bookings

The provider saves recurring hours, exceptions, and holiday preferences. [SlotGenerator](../backend/app/Services/SlotGenerator.php) combines those settings with blocking bookings when the client requests available times. The booking form sends the selected service, date, time, and location. The booking request checks the selected barangay and pin. [BookingService](../backend/app/Services/BookingService.php) checks booking rules and takes a provider-profile lock before validating overlaps and creating the booking, location, status history, and payment records.

[BookingStateMachine](../backend/app/Services/BookingStateMachine.php) controls accepted/rejected, in-progress, completed, cancelled, and disputed states. It checks the actor and transition, records history, and requires verified payment for completion. [BookingPolicy](../backend/app/Policies/BookingPolicy.php) separately governs access and actions for a specific booking.

[BookingExportButton](../frontend/src/components/bookings/BookingExportButton.jsx) uses the same paginated booking list for Admin, Super Admin, and Provider PDFs. It passes the selected inclusive scheduled-date range and active filters, collects all returned pages, and hands the rows to [pdfDownloads.js](../frontend/src/utils/pdfDownloads.js). Provider ownership comes from the signed-in account on the server. The PDF generator formats the returned details, wraps cells, repeats column headings, and adds page numbers.

### Payments, receipts, and reviews

A booking has one payment. Cash and online payments share the lifecycle. Online payments can accept uploaded proof and a reference for review. [PaymentService](../backend/app/Services/PaymentService.php) compares the amounts, handles proof and decisions in transactions, and records relevant notifications and audits.

The provider [Payment Information screen](../frontend/src/pages/provider/payment-methods/PaymentMethodsPage.jsx) uses the owner-specific [payment information endpoints](../backend/app/Http/Controllers/Api/Provider/PaymentMethodController.php). The account-number field is encrypted. Booking payment responses use the masked reference. When editing an account would alter a payment’s referenced method, the save path creates a new current record and keeps the older reference. Clients can access payment instructions or files only where the relevant policies allow. Receipts and earnings exports are generated in the frontend.

[ReviewService](../backend/app/Services/ReviewService.php) permits a booking’s client to review completed work once. Providers can reply. The admin review workflow manages visibility and archiving. Public provider ratings use the stored aggregate fields.

### Messaging, reports, and administrative decisions

[MessagingService](../backend/app/Services/MessagingService.php) works with client–provider conversation pairs. It checks the conversation or source booking, saves or updates messages, updates unread state, and can send an automated reply. [ChatModerationService](../backend/app/Services/ChatModerationService.php) compares messages with configured rules. [ChatViolationService](../backend/app/Services/ChatViolationService.php) handles warning, suspension, or dismissal decisions. The moderation page shows the flagged evidence relevant to the case.

Clients and providers submit reports, while admins review or resolve them. Qualifying resolved provider reports can create a provider violation and update performance aggregates. [AccountSuspensionService](../backend/app/Services/AccountSuspensionService.php) records suspension, timing, the responsible administrator, and the reason in the audit trail. [SuspensionAppealController](../backend/app/Http/Controllers/Api/SuspensionAppealController.php) authenticates appeal requests with account credentials, saves appeal submissions, and applies an eligible restoration after approval. The structured reason helper checks predefined selections and custom explanations.

### Audits, notifications, and real-time refresh

[AuditLogger](../backend/app/Support/AuditLogger.php) records account events and important actions. [AuditLog](../backend/app/Models/AuditLog.php) scopes provider results by the signed-in user and explicitly owned record types. [AuditLogResource](../backend/app/Http/Resources/Admin/AuditLogResource.php) selects the provider-safe response fields. The dashboard shares the audit page between Admin and Provider with role-specific API endpoints and projections. Super Admin audit-list and export routes are excluded by role. Historical User Management actions removed from the interface can still have corresponding backend routes and stored history.

[Realtime](../backend/app/Support/Realtime.php) and the [frontend synchronization hook](../frontend/src/hooks/useRealtimeSync.js) send and receive change signals rather than duplicating record data in broadcasts. The browser then refreshes its authorized API queries. Pusher and Echo supply the channel connection when configured. Database notifications supply persistent user-facing notices.

## Database relationship map

| Records | How they connect |
| --- | --- |
| Users, barangays, provider profiles | A user can reference a barangay. A provider profile belongs to one account and links to its base barangay, service areas, skills, work experience, and verification documents. |
| Catalog and schedules | A service belongs to a provider profile and category. Availability rules and exceptions belong to the provider profile. |
| Bookings | Each booking references a client, provider, and service. Exact location is stored separately. History rows record state transitions. |
| Payments and reviews | A booking has one payment and at most one review. A payment can reference a provider payment method and have multiple proofs. |
| Conversations and enforcement | A conversation pairs a client and provider user and contains messages. Moderation cases, reports, provider violations, and appeals track their respective actions and subjects. |
| Administration and runtime | Audit records reference an actor and polymorphic subject. FAQs and settings store configurable content. Laravel tables support sessions, reset challenges, cache, jobs, and notifications. |

See [source review notes](SOURCE_REVIEW_NOTES.md) for behavior to verify separately. The older [ERD](database/ERD.md) is useful for orientation, while migrations describe the current schema.

