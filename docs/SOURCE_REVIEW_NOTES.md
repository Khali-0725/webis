# SERBISYOLINK source review notes

These observations refer to the checked-in implementation. This documentation pass leaves application behavior unchanged.

| Area | Observation | Where to verify |
| --- | --- | --- |
| Booking archive and restore | Archive removes a blocking booking from ordinary availability queries. Restore reactivates the row without running the booking service’s overlap check. A replacement booking in the same timeslot could create a conflict after restore. | [BookingController](../backend/app/Http/Controllers/Api/BookingController.php), [BookingService](../backend/app/Services/BookingService.php) |
| Booking location policy | An assigned provider can view the exact location for any booking status other than pending, including rejected and cancelled records. The dedicated location route records Admin reads, while the booking detail route can attach the location independently. | [BookingPolicy](../backend/app/Policies/BookingPolicy.php), [BookingController](../backend/app/Http/Controllers/Api/BookingController.php) |
| Payment archive and job completion | The booking state machine requires a verified payment through the regular payment relation. Archiving a payment can hide it from that relation and prevent completion until it is restored. | [PaymentController](../backend/app/Http/Controllers/Api/PaymentController.php), [Booking model](../backend/app/Models/Booking.php), [BookingStateMachine](../backend/app/Services/BookingStateMachine.php) |
| Historical account actions | The User Management buttons for Flag and Terminate were removed in an earlier revision. The corresponding role-protected API actions remain present. Confirm the intended API policy independently before changing it. | [User Management](../frontend/src/pages/admin/users/UserListPage.jsx), [API routes](../backend/routes/api.php) |
| Deployment differences | Application tests use SQLite. The documented deployment uses a MySQL-compatible database, and the container startup command applies migrations. Transactions, locking, schema changes, and database-specific queries should be checked against the intended deployment engine. | [PHPUnit config](../backend/phpunit.xml), [Dockerfile](../backend/Dockerfile), [deployment notes](deployment/DEPLOYMENT.md) |

The table records review findings, not changes to the application or claims about live production data.

