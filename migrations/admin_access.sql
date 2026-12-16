-- Run after super_admin_dashboard.sql. Existing overview administrators
-- with role management receive the two new administration capabilities.
START TRANSACTION;
INSERT INTO permission_category (CategoryName)
SELECT n FROM (SELECT 'Audit' n UNION ALL SELECT 'Users') c
WHERE NOT EXISTS (SELECT 1 FROM permission_category WHERE CategoryName=c.n);
INSERT INTO permission (PermissionName, CategoryID)
SELECT n, (SELECT MIN(CategoryID) FROM permission_category WHERE CategoryName=c.category)
FROM (SELECT 'audit.view' n, 'Audit' category UNION ALL SELECT 'users.manage','Users') c
WHERE NOT EXISTS (SELECT 1 FROM permission WHERE PermissionName=c.n);
INSERT INTO role_permission (RoleID,PermissionID)
SELECT r.RoleID,p.PermissionID FROM church_role r CROSS JOIN permission p
WHERE p.PermissionName IN ('audit.view','users.manage') AND r.IsActive=1 AND r.IsSystemRole=1
AND (SELECT COUNT(DISTINCT existing.PermissionName) FROM role_permission rp
     JOIN permission existing USING(PermissionID)
     WHERE rp.RoleID=r.RoleID AND existing.PermissionName IN ('reports.super_admin','roles.manage') AND existing.IsActive=1)=2
AND NOT EXISTS (SELECT 1 FROM role_permission rp WHERE rp.RoleID=r.RoleID AND rp.PermissionID=p.PermissionID);
COMMIT;
