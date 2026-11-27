# SISKO data model

```mermaid
erDiagram
  USERS ||--o{ USER_ROLES : has
  ROLES ||--o{ USER_ROLES : grants
  USERS ||--o{ CLASS_ASSIGNMENTS : assigned
  CLASSES ||--o{ CLASS_ASSIGNMENTS : scopes
  ACADEMIC_YEARS ||--o{ CLASS_ASSIGNMENTS : retains
  ACADEMIC_YEARS ||--o{ CLASSES : scopes
  CLASSES ||--o{ CLASS_MEMBERS : contains
  STUDENTS ||--o{ CLASS_MEMBERS : enrolled
  CLASSES ||--o{ SCHEDULES : schedules
  TEACHERS ||--o{ SCHEDULES : teaches
  SUBJECTS ||--o{ SCHEDULES : covers
  SCHEDULES ||--o{ TEACHING_SESSIONS : instantiates
  STUDENTS ||--o{ PERMISSION_REQUESTS : requests
  STUDENTS ||--o{ DAILY_ATTENDANCES : daily
  TEACHING_SESSIONS ||--o{ SUBJECT_ATTENDANCES : records
  TEACHING_SESSIONS ||--o| TEACHER_ATTENDANCES : teacher
  TEACHING_SESSIONS ||--o| TEACHING_JOURNALS : documents
  TEACHING_SESSIONS ||--o{ ASSIGNMENTS : assigns
  STUDENTS ||--o{ VIOLATIONS : incident
  VIOLATION_CATEGORIES ||--o{ VIOLATIONS : classifies
  USERS ||--o{ AUDIT_LOGS : acts
  USERS ||--o{ NOTIFICATIONS : receives
```

All SISKO domain identifiers use UUIDs. User identity retains Laravel's numeric internal key for package compatibility and exposes an immutable UUID publicly. Historical class membership and class assignments use start/end dates.
