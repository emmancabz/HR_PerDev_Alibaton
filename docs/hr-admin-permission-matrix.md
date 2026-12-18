# P&D role separation — implementation baseline

Status: Proposed action-level access matrix for review, not yet enforced.
Base: `dd838bc` (Super Admin governance UI branch).

## Why change this?

- Admin and HR navigation share the same module child workspaces in AuthenticatedLayout.tsx, and the HR routes render the same module administration pages.
- User::isPerformanceOperator() includes both Admin and HR; PerformanceService currently exposes both configurePerformance and operatePerformance to that group.
- HRPersonnelAccessTest explicitly expects HR to configure Performance and govern non-admin personnel. Changing these expectations requires an intentional policy change and replacement tests.
- RolePermissionService covers five Super Admin governance read permissions, not all operational module actions.
- Learning already has distinct course-version policies, including explicit collaborator and lifecycle checks. Preserve these rather than granting blanket publishing or authorship.

## Target permission matrix

A = authorized subject to existing object, lifecycle and assignment checks.
R = read/monitor authorized records only. D = draft, submit, coordinate or recommend; no final governance decision. G = governance oversight only, not operational mutation. — = denied by default.
All users may manage their own profile/security/preferences. Users with explicit personnel-based assignments retain only their assigned workflow actions. Super Admin is not an implicit module operator.

| Module / action | Super Admin | Admin | HR | User |
|---|---|---|---|---|
| Governance dashboard, role policy, security and audit | A | — | — | — |
| P&D module health and overview | G | A (operational health; governance view only by override) | R (HR operations only) | — |
| Account directory, provisioning, access, role changes | A | A (non-Super Admin, existing canonical constraints) | R (authorized personnel directory only) | Own profile |
| Archive/restore identity, retention, integrations | G (system oversight) | A (existing safeguards) | — | — |
| Performance: configure review templates, cycles, KPI templates and evaluator rules | G | A | R | — |
| Performance: monitor reviews, coordinate evidence and development follow-up | G | A | D | Own/assigned |
| Performance: finalize, reopen, governance exceptions and calibration approval | G | A | D | Assigned evaluation/acknowledgment |
| Competency: configure frameworks, role profiles, scales and cycles | G | A | R | — |
| Competency: coordinate assessments, review evidence, identify gaps | G | A | D | Own/assigned |
| Competency: approve or close assessments/cycles, publish framework changes | G | A | D | — |
| Learning: requests, assignments and completions | G | A | A (operational scope) | Own/assigned |
| Learning: draft/course builder and submit for review | G | Explicit existing authorization only | A (explicit owner/author authorization) | Explicit existing assignment only |
| Learning: approval/publication/archival governance | G | A (explicit publisher authorization, lifecycle checks) | D (prepare/submit only) | — |
| LMS: course player, attempts, certificates and transcript | — | R (authorized reports) | R (authorized reports) | Own/assigned |
| Training: schedule sessions, enroll eligible participants, attendance | G | A | A (operational scope) | Own/assigned |
| Training: finalize official results, override/void governed records | G | A | D | — |
| Succession: monitor readiness, prepare nominations and development plans | G | A | D | Own/assigned where permitted |
| Succession: critical position configuration and final approvals | G | A | D | — |
| Recognition: nomination queue, verify evidence and recommend awards | G | A | D | Own/assigned |
| Recognition: award criteria, final approval, revoke awards | G | A | D | — |
| HR reports and permitted exports | G | A | A (HR records only; no security logs) | Own records |
| System configuration, audit log and backup/recovery operation | A (governance; backup subject to actual infrastructure capability) | A (authorized subsystem settings only) | — | — |

Do not introduce new request/approval workflows or assume backup/restore functionality exists simply to fulfill this table. Where no draft/recommendation workflow exists, keep HR read-only until it is explicitly implemented and tested.

## Implementation order

1. Centralize explicit action capabilities; distinguish HR operational rights from Admin governance rights. Preserve existing Super Admin sensitive permission protections.
2. Separate personnel views and mutations: HR personnel directory stays available read-only, with account access links, role changes, suspension, archiving and restoration reserved to authorized Admin/Super Admin. Rename navigation to Personnel for HR. Prevent HR escalation through all existing endpoints.
3. Split Performance configuration from operation; protect service methods and both gateway and internal-service routes, not just UI visibility.
4. Implement the per-module action split for Competency, Learning, Training, Succession and Recognition. Preserve versioning, explicit evaluator/author/publisher permissions and workflow integrity.
5. Align HR sidebar, page tabs, buttons, dashboard shortcuts, search, header notifications, reports and cache keys with actual capabilities. Keep the approved existing black-and-gold UI.
6. Add role-specific regression tests and execute isolated CI; no production deployment before review and verification.

## Acceptance checks

- HR cannot change user roles/access or system configuration via direct URL/API or alternate route; request returns 403 and state remains unchanged.
- HR can still read authorized personnel and carry out agreed operational work.
- HR cannot alter governed templates, cycles, approval state or published records, including via forged payloads or internal service forwarding.
- Admin retains explicitly authorized administration and governance. Admin does not gain unrestricted course author/reviewer/publisher or evaluator authority.
- Super Admin governance remains separate from ordinary operational roles. User requests remain constrained by identity and explicit assignments.
- Dashboard, navigation, notifications and search expose only authorized actions; direct API protection is independently tested.
- No database migration or production deployment is implied by this document.
