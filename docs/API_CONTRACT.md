# SISKO API contract (v1)

Base URL: `/api/v1`. JSON envelope: `{ "success": true, "message": "...", "data": {}, "meta": {} }`. Validation failures return HTTP 422; unauthenticated requests 401; unauthorized 403; absent records 404; state conflicts 409. Authenticated endpoints use Sanctum SPA session cookies. For a separate first-party SPA, call `/sanctum/csrf-cookie` first, use credentialed requests, and configure matching stateful domains, HTTPS, and CORS origins.

| Method | URL | Authentication / access | Body | Result |
|---|---|---|---|---|
| POST | `/auth/login` | Public; 10/min route limit and 5 failed attempts/email+IP/min | `email`, `password` | User profile with roles; 200 |
| POST | `/auth/logout` | Session user | — | Invalidates session; 200 |
| GET | `/auth/me` | Session user | — | Safe user profile; 200 |
| GET | `/permissions` | Session user; homeroom results are class scoped | optional pagination | Permission list; 200 |
| POST | `/permissions` | Admin or duty staff | `student_id`, `type` (`parent`,`medical`), `reason`, `submitter_name`, `submitter_relationship`, `starts_on`, `ends_on`, required `document` (PDF/JPG/PNG ≤10 MB) | Pending request; 201. Records physical submission at school. |
| POST | `/permissions/{id}/verify` | Admin or duty staff | `status` (`approved`,`rejected`), `rejection_reason` required on rejection | Verified request; 200, conflict 409 |
| GET | `/permissions/{id}/document` | Admin/duty staff or assigned homeroom teacher for that student | — | Private attachment download; 200 |
| GET | `/schedules` | Admin, assigned teacher, or staff assigned to class | — | Schedules; 200 |
| POST | `/schedules` | Admin | Class, teacher, subject, academic year UUIDs; weekday 1–7; `starts_at`, `ends_at` (`HH:mm`), optional `room` | Creates a recurring weekly schedule; overlap on teacher/class/room returns 409 |
| PUT | `/schedules/{id}` | Admin | Same required fields as schedule creation; optional `reason` | Updates recurring schedule without changing existing teaching-session snapshots; overlap returns 409 |
| POST | `/teaching-sessions` | Admin or assigned teacher | `schedule_id`, `session_date` | Creates an actual session snapshot; 201 |
| GET | `/teaching-sessions` | Admin, assigned teacher, or assigned homeroom teacher | optional `from`, `to` | Scoped actual sessions; 200 |
| POST | `/teaching-sessions/{id}/teacher-attendance` | Session teacher or admin | `status`: `present`, `late`, `absent`, `cancelled` | Records teacher status; 200 |
| POST | `/teaching-sessions/{id}/subject-attendance` | Session teacher or admin; session in progress | `attendance`: array of `{student_id,status}` | Records per-session student attendance; 201 |
| POST | `/teaching-sessions/{id}/journal` | Session teacher or admin; session in progress | `material`, `activities`, optional `notes` | Completes session with a journal; 201 |
| GET | `/assignments` | Admin, teacher, or assigned class staff | optional pagination | Scoped assignment list; 200 |
| GET | `/teaching-journals` | Admin, assigned teacher, or assigned homeroom teacher | optional pagination | Scoped teaching journals; 200 |
| GET | `/classes/{classId}/attendance` | Admin or assigned homeroom teacher | `from`, `to` | Daily and subject attendance details for class; 200 |
| POST | `/teaching-sessions/{id}/assignments` | Session teacher or admin; session absent/cancelled | `title`, `description`, optional `attachment`, `deadline` | Creates replacement task; 201 |
| POST | `/assignments/{id}/distribute` | Secretary assigned to task class | — | Marks task distributed; 200 |
| POST | `/daily-attendance` | Secretary assigned to class | `class_id`, `date`, `attendance` array of `{student_id,status}` | Creates once-per-day attendance; existing or approved permission rows return 409 |
| POST | `/daily-attendance/{id}/correct` | Admin | `status`, required `reason` | Audited daily attendance correction; 200 |
| POST | `/subject-attendance/{id}/correct` | Admin | `status`, required `reason` | Audited lesson attendance correction; 200 |
| GET | `/violations` | Admin, duty staff, or assigned homeroom teacher | optional pagination | Scoped violation list; 200 |
| POST | `/violations` | Admin or duty staff | `student_id`, `category_id`, `description`, `occurred_at`, optional `location`, `evidence` | Records an incident without assigning punishment; 201 |
| GET | `/notifications` | Session user | optional pagination | Only the authenticated user's notifications; 200 |
| POST | `/notifications/{id}/read` | Session user; own notification | — | Marks notification read; 200 |
| GET | `/reports/daily-attendance` | Admin or assigned class staff | `from`, `to`, optional `class_id`, optional `export=csv` | Grouped daily totals or CSV download; 200 |
| GET | `/reports/monthly-attendance` | Admin or assigned class staff | `from`, `to`, optional `class_id`, optional `export=csv` | Grouped totals for requested month range or CSV; 200 |
| GET | `/reports/semester-attendance` | Admin or assigned class staff | `from`, `to`, optional `class_id`, optional `export=csv` | Grouped totals for requested semester range or CSV; 200 |
| GET | `/reports/class-activity` | Admin or assigned homeroom teacher | `class_id`, `from`, `to` | Class-scoped aggregate activity; 200 |
| GET | `/reports/teacher-attendance` | Admin or assigned teacher | `from`, `to` | Scoped teacher attendance records; 200 |
| GET | `/assignments/{id}/document` | Admin, task teacher, or class secretary | — | Private assignment attachment; 200 |
| GET | `/violations/{id}/evidence` | Admin/duty staff or assigned homeroom teacher | — | Private violation evidence; 200 |
| GET | `/master-data/{resource}` | Admin, duty staff, or staff with relevant school/class scope | Resource: `students`, `teachers`, `classes`, `subjects`, `academic-years`, `holidays`, `violation-categories` | Paginated master data; 200 |
| POST | `/master-data/{resource}` | Admin | Fields depend on resource; UUID foreign keys required | Creates master record; 201 |
| PATCH | `/master-data/{resource}/{id}` | Admin | Fields to update plus optional `reason` | Updates master record with audit; 200 |
| DELETE | `/master-data/{resource}/{id}` | Admin | `reason` required | Deletes an unreferenced master record; referenced data returns 409 |
| GET | `/admin/users` | Admin | optional pagination | User accounts and roles; 200 |
| GET | `/admin/audit-logs` | Admin | optional `action`, `resource_type`, `from`, `to` filters | Read-only paginated audit events; 200 |
| POST | `/admin/users` | Admin | `name`, `email`, `password` (12+ chars), `roles[]` | Creates account and assigns allowed roles; 201 |
| PATCH | `/admin/users/{uuid}` | Admin | Optional `name`, `email`, `password`, `roles[]` | Updates account and audits role changes; 200 |
| POST | `/admin/classes/{classId}/assignments/{role}` | Admin; role is `wali_kelas` or `sekretaris_kelas` | `user_uuid`, `academic_year_id`, `starts_on`, optional `reason` | Closes current assignment and adds history; 200 |
| POST | `/admin/class-members` | Admin | `student_id`, `class_id`, `starts_on`, optional `ends_on`, `reason` | Adds dated class enrollment; 201 |

SPA login uses Laravel session cookies, CSRF, and `auth:sanctum`. Master-data editing, enrollment, account management, correction workflows, and export formats use the endpoints above. IDs use UUID strings except the internal user key. Requests must use HTTPS outside local development.

## Assumptions

- Permission is pending until a staff member verifies a physically submitted paper. Parent access is intentionally absent.
- Parent permission duration counts weekdays excluding configured school holidays. Medical dates follow the doctor's explicit range; the range is preserved as submitted.
- Daily attendance is unique per student/date; lesson attendance is unique per student/session. Admin corrections require a reason and write old/new values to the audit log.
- The first local demo password is configurable with `SISKO_DEMO_PASSWORD`; change it immediately and never use demo accounts in production.
