-- Apply before deploying the dashboard guard. Only the demo's full-access
-- system role is mapped automatically. For other installations set
-- @overview_role_id to the approved full-access role in this session first.
START TRANSACTION;
INSERT INTO permission (PermissionName, CategoryID)
SELECT 'reports.super_admin', CategoryID FROM permission
WHERE PermissionName = 'reports.view'
AND NOT EXISTS (SELECT 1 FROM permission WHERE PermissionName = 'reports.super_admin');

INSERT INTO role_permission (RoleID, PermissionID)
SELECT r.RoleID, p.PermissionID
FROM church_role r JOIN permission p ON p.PermissionName = 'reports.super_admin'
WHERE r.IsActive = 1 AND (
    r.RoleID = @overview_role_id OR (
        @overview_role_id IS NULL AND r.IsSystemRole = 1
        AND r.RoleName = 'Administrator'
        AND EXISTS (SELECT 1 FROM migration WHERE MigrationName = 'demo.seed.v1')
        AND NOT EXISTS (
            SELECT 1 FROM permission other WHERE other.IsActive = 1
            AND other.PermissionID <> p.PermissionID AND NOT EXISTS (
                SELECT 1 FROM role_permission assigned
                WHERE assigned.RoleID = r.RoleID AND assigned.PermissionID = other.PermissionID
            )
        )
    )
) AND NOT EXISTS (
    SELECT 1 FROM role_permission existing
    WHERE existing.RoleID = r.RoleID AND existing.PermissionID = p.PermissionID
);
COMMIT;
