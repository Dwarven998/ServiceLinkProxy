<?php
require_once '../config/session.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

// Check if user is admin or superadmin
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['user_role'], ['admin', 'superadmin'], true)) {
    header('Location: ../login.php');
    exit;
}

$current_role = $_SESSION['user_role'];
$message = '';
$error = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'create':
                $first_name = trim($_POST['first_name']);
                $last_name = trim($_POST['last_name']);
                $email = trim($_POST['email']);
                $password = $_POST['password'];
                $role = $_POST['role'];
                // Logic based on role: User (staff) needs campus, Admin needs department
                $department_id = ($role === 'department_admin') ? ($_POST['department_id'] ?: null) : null;
                $campus_id = ($role === 'staff') ? ($_POST['campus_id'] ?: null) : null;
                $user_number = trim($_POST['user_number']) ?: null;

                if (empty($first_name) || empty($last_name) || empty($email) || empty($password)) {
                    $error = 'Please fill in all required fields.';
                } else {
                    try {
                        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
                        $stmt->execute([$email]);
                        if ($stmt->fetch()) {
                            $error = 'Email already exists.';
                        } else {
                            $password_hash = password_hash($password, PASSWORD_DEFAULT);
                            $stmt = $pdo->prepare("
                                INSERT INTO users (first_name, last_name, email, password_hash, role, department_id, campus_id, user_number, is_active, created_at) 
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())
                            ");
                            $stmt->execute([$first_name, $last_name, $email, $password_hash, $role, $department_id, $campus_id, $user_number]);
                            $message = 'User account created successfully!';
                        }
                    } catch (PDOException $e) {
                        $error = 'Error creating user: ' . $e->getMessage();
                    }
                }
                break;

            case 'update':
                $user_id = $_POST['user_id'];
                $first_name = trim($_POST['first_name']);
                $last_name = trim($_POST['last_name']);
                $email = trim($_POST['email']);
                $role = $_POST['role'];
                $department_id = ($role === 'department_admin') ? ($_POST['department_id'] ?: null) : null;
                $campus_id = ($role === 'staff') ? ($_POST['campus_id'] ?: null) : null;
                $user_number = trim($_POST['user_number']) ?: null;
                $is_active = isset($_POST['is_active']) ? 1 : 0;

                try {
                    $stmt = $pdo->prepare("
                        UPDATE users 
                        SET first_name = ?, last_name = ?, email = ?, role = ?, department_id = ?, campus_id = ?, 
                            user_number = ?, is_active = ?, updated_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt->execute([$first_name, $last_name, $email, $role, $department_id, $campus_id, $user_number, $is_active, $user_id]);
                    $message = 'User updated successfully!';
                } catch (PDOException $e) {
                    $error = 'Error updating user: ' . $e->getMessage();
                }
                break;

            case 'delete':
                $user_id = $_POST['user_id'];
                try {
                    $stmt = $pdo->prepare("UPDATE users SET is_active = 0, updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$user_id]);
                    $message = 'User deactivated successfully!';
                } catch (PDOException $e) {
                    $error = 'Error deactivating user: ' . $e->getMessage();
                }
                break;
        }
    }
}

// Get Data for Dropdowns
$departments = [];
try {
    $stmt = $pdo->query("SELECT * FROM departments WHERE is_active = 1 ORDER BY name");
    $departments = $stmt->fetchAll();
} catch (PDOException $e) {
}

$campuses = [];
try {
    $stmt = $pdo->query("SELECT * FROM campuses WHERE is_active = 1 ORDER BY name");
    $campuses = $stmt->fetchAll();
} catch (PDOException $e) {
}

// Smart Filter
$q = trim($_GET['q'] ?? '');
$where_conditions = [];
$params = [];

if ($q !== '') {
    $where_conditions[] = "(u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR u.user_number LIKE ?)";
    $search_param = "%$q%";
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get users
$users = [];
try {
    $stmt = $pdo->prepare("
        SELECT u.*, d.name as department_name, c.name as campus_name 
        FROM users u 
        LEFT JOIN departments d ON u.department_id = d.id 
        LEFT JOIN campuses c ON u.campus_id = c.id 
        $where_clause
        ORDER BY u.created_at DESC
    ");
    $stmt->execute($params);
    $users = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = 'Error fetching users.';
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users - ServiceLink</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --sidebar-width: 260px;
            --navbar-height: 70px;
            --primary-color: #5a4ad1;
            --bg-color: #f4f7fa;
        }

        html,
        body {
            height: 100%;
            overflow: hidden;
            background-color: var(--bg-color);
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Inter', sans-serif;
        }

        .navbar {
            height: var(--navbar-height);
            position: fixed;
            top: 0;
            right: 0;
            left: 0;
            z-index: 1030;
            background: rgba(255, 255, 255, 0.95) !important;
            backdrop-filter: blur(10px);
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }

        .dashboard-content {
            margin-top: var(--navbar-height);
            margin-left: var(--sidebar-width);
            padding: 1.25rem 1.5rem;
            height: calc(100vh - var(--navbar-height));
            display: flex;
            flex-direction: column;
            overflow: hidden;
            transition: margin-left 0.3s ease;
        }

        .table-container {
            flex-grow: 1;
            overflow-y: auto;
            min-height: 0;
        }

        .custom-scrollbar::-webkit-scrollbar {
            width: 6px;
        }

        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: rgba(0, 0, 0, 0.1);
            border-radius: 10px;
        }

        .card {
            border-radius: 0.75rem;
            border: none;
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.04);
        }

        .table-custom th {
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.75rem;
            color: #6c757d;
            border-bottom: 2px solid #f0f2f5;
            background-color: #f8f9fa;
            position: sticky;
            top: 0;
            z-index: 1;
        }

        .form-control,
        .form-select {
            border-radius: 0.5rem;
            font-size: 0.875rem;
        }

        @media (max-width: 991.98px) {
            .dashboard-content {
                margin-left: 0;
            }
        }
    </style>
</head>

<body>
    <?php include '../includes/top_nav.php'; ?>
    <div class="container-fluid p-0">
        <?php include '../includes/sidebar.php'; ?>
        <main class="dashboard-content">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-shrink-0">
                <h1 class="h4 fw-bold text-dark mb-0 d-flex align-items-center">
                    <i class="fas fa-users text-success me-2"></i> Manage Users
                </h1>
                <button type="button" class="btn btn-sm btn-success rounded-3 px-3 fw-medium shadow-sm" data-bs-toggle="modal" data-bs-target="#createUserModal">
                    <i class="fas fa-plus me-2"></i> Add User
                </button>
            </div>

            <?php if ($message): ?>
                <div class="alert alert-success border-0 shadow-sm rounded-3 mb-3 flex-shrink-0"><?php echo htmlspecialchars($message); ?></div>
            <?php endif; ?>

            <div class="card border-0 shadow-sm mb-3 flex-shrink-0">
                <div class="card-body p-3">
                    <form method="GET" class="input-group input-group-sm">
                        <span class="input-group-text bg-light border-end-0 text-muted"><i class="fas fa-search"></i></span>
                        <input type="text" class="form-control border-start-0 ps-0" name="q" value="<?php echo htmlspecialchars($q); ?>" placeholder="Search by name, email, or user number...">
                        <button class="btn btn-success px-4" type="submit">Filter</button>
                    </form>
                </div>
            </div>

            <div class="card border-0 shadow-sm flex-grow-1 d-flex flex-column min-vh-0">
                <div class="table-container custom-scrollbar">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-4">User Details</th>
                                <th>Role</th>
                                <th>Department</th>
                                <th>Campus</th>
                                <th>Status</th>
                                <th class="text-end pe-4">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($users)): ?>
                                <tr>
                                    <td colspan="6" class="text-center py-5 text-muted">No users found.</td>
                                </tr>
                                <?php else: foreach ($users as $u): ?>
                                    <tr>
                                        <td class="ps-4">
                                            <div class="fw-bold text-dark"><?php echo htmlspecialchars($u['first_name'] . ' ' . $u['last_name']); ?></div>
                                            <div class="small text-muted"><?php echo htmlspecialchars($u['email']); ?></div>
                                        </td>
                                        <td><span class="badge bg-light text-dark border"><?php echo ($u['role'] === 'department_admin') ? 'Admin' : 'User'; ?></span></td>
                                        <td class="small"><?php echo htmlspecialchars($u['department_name'] ?: '—'); ?></td>
                                        <td class="small"><?php echo htmlspecialchars($u['campus_name'] ?: '—'); ?></td>
                                        <td><span class="badge bg-<?php echo $u['is_active'] ? 'success' : 'secondary'; ?> rounded-pill"><?php echo $u['is_active'] ? 'Active' : 'Inactive'; ?></span></td>
                                        <td class="text-end pe-4">
                                            <div class="btn-group btn-group-sm">
                                                <button class="btn btn-outline-primary" onclick='editUser(<?php echo htmlspecialchars(json_encode($u), ENT_QUOTES, 'UTF-8'); ?>)'><i class="fas fa-edit"></i></button>
                                                <button class="btn btn-outline-danger" onclick="deleteUser(<?php echo $u['id']; ?>, '<?php echo htmlspecialchars(addslashes($u['first_name'])); ?>')"><i class="fas fa-power-off"></i></button>
                                            </div>
                                        </td>
                                    </tr>
                            <?php endforeach;
                            endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <!-- Create User Modal -->
    <div class="modal fade" id="createUserModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold"><i class="fas fa-user-plus text-success me-2"></i>Add User</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body p-4">
                        <input type="hidden" name="action" value="create">
                        <div class="row g-3">
                            <div class="col-md-6"><label class="form-label small fw-bold">First Name</label><input type="text" class="form-control" name="first_name" required></div>
                            <div class="col-md-6"><label class="form-label small fw-bold">Last Name</label><input type="text" class="form-control" name="last_name" required></div>
                            <div class="col-12"><label class="form-label small fw-bold">Email</label><input type="email" class="form-control" name="email" required></div>
                            <div class="col-md-6"><label class="form-label small fw-bold">Password</label><input type="password" class="form-control" name="password" required></div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Role</label>
                                <select class="form-select" id="create_role" name="role" required onchange="toggleFormFields('create')">
                                    <option value="staff" selected>User</option>
                                    <option value="department_admin">Admin</option>
                                </select>
                            </div>
                            <div class="col-md-12" id="create_dept_col" style="display:none;">
                                <label class="form-label small fw-bold">Department</label>
                                <select class="form-select" name="department_id">
                                    <option value="">Select Department</option>
                                    <?php foreach ($departments as $d) echo "<option value='{$d['id']}'>{$d['name']}</option>"; ?>
                                </select>
                            </div>
                            <div class="col-md-12" id="create_campus_col">
                                <label class="form-label small fw-bold">Campus</label>
                                <select class="form-select" name="campus_id">
                                    <option value="">Select Campus</option>
                                    <?php foreach ($campuses as $c) echo "<option value='{$c['id']}'>{$c['name']}</option>"; ?>
                                </select>
                            </div>
                            <div class="col-md-6"><label class="form-label small fw-bold">User #</label><input type="text" class="form-control" name="user_number"></div>
                        </div>
                    </div>
                    <div class="modal-footer border-0 pt-0"><button type="submit" class="btn btn-success px-4 rounded-3 fw-bold">Create User</button></div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit User Modal -->
    <div class="modal fade" id="editUserModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold"><i class="fas fa-user-edit text-primary me-2"></i>Edit User</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body p-4">
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="user_id" id="edit_user_id">
                        <div class="row g-3">
                            <div class="col-md-6"><label class="form-label small fw-bold">First Name</label><input type="text" class="form-control" id="edit_first_name" name="first_name" required></div>
                            <div class="col-md-6"><label class="form-label small fw-bold">Last Name</label><input type="text" class="form-control" id="edit_last_name" name="last_name" required></div>
                            <div class="col-12"><label class="form-label small fw-bold">Email</label><input type="email" class="form-control" id="edit_email" name="email" required></div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Role</label>
                                <select class="form-select" id="edit_role" name="role" required onchange="toggleFormFields('edit')">
                                    <option value="staff">User</option>
                                    <option value="department_admin">Admin</option>
                                </select>
                            </div>
                            <div class="col-md-6" id="edit_dept_col">
                                <label class="form-label small fw-bold">Department</label>
                                <select class="form-select" id="edit_department_id" name="department_id">
                                    <option value="">Select Department</option>
                                    <?php foreach ($departments as $d) echo "<option value='{$d['id']}'>{$d['name']}</option>"; ?>
                                </select>
                            </div>
                            <div class="col-md-6" id="edit_campus_col">
                                <label class="form-label small fw-bold">Campus</label>
                                <select class="form-select" id="edit_campus_id" name="campus_id">
                                    <option value="">Select Campus</option>
                                    <?php foreach ($campuses as $c) echo "<option value='{$c['id']}'>{$c['name']}</option>"; ?>
                                </select>
                            </div>
                            <div class="col-12 d-flex align-items-center mt-3">
                                <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="edit_is_active" name="is_active"><label class="form-check-label fw-medium ms-2" for="edit_is_active">Account Active</label></div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-0 pt-0"><button type="submit" class="btn btn-primary px-4 rounded-3 fw-bold">Update User</button></div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleFormFields(prefix) {
            const role = document.getElementById(prefix + '_role').value;
            const deptCol = document.getElementById(prefix + '_dept_col');
            const campusCol = document.getElementById(prefix + '_campus_col');

            if (role === 'staff') { // User
                deptCol.style.display = 'none';
                campusCol.style.display = 'block';
            } else if (role === 'department_admin') { // Admin
                deptCol.style.display = 'block';
                campusCol.style.display = 'none';
            }
        }

        function editUser(user) {
            document.getElementById('edit_user_id').value = user.id;
            document.getElementById('edit_first_name').value = user.first_name;
            document.getElementById('edit_last_name').value = user.last_name;
            document.getElementById('edit_email').value = user.email;
            document.getElementById('edit_role').value = user.role;
            document.getElementById('edit_department_id').value = user.department_id || '';
            document.getElementById('edit_campus_id').value = user.campus_id || '';
            document.getElementById('edit_is_active').checked = user.is_active == 1;

            toggleFormFields('edit');
            new bootstrap.Modal(document.getElementById('editUserModal')).show();
        }

        function deleteUser(id, name) {
            if (confirm('Deactivate ' + name + '?')) {
                const f = document.createElement('form');
                f.method = 'POST';
                f.innerHTML = `<input type="hidden" name="action" value="delete"><input type="hidden" name="user_id" value="${id}">`;
                document.body.appendChild(f);
                f.submit();
            }
        }

        document.addEventListener('DOMContentLoaded', () => {
            document.body.style.opacity = '1';
            toggleFormFields('create'); // Init create modal state
        });
    </script>
</body>

</html>