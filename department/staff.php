<?php
require_once '../config/session.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

// Check if user is department admin
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] != 'department_admin') {
    header('Location: ../login.php');
    exit;
}

$department_id = $_SESSION['department_id'];
$department_name = 'Department';
try {
    $stmt = $pdo->prepare("SELECT name FROM departments WHERE id = ?");
    $stmt->execute([$department_id]);
    $dept = $stmt->fetch();
    if ($dept) $department_name = $dept['name'];
} catch (PDOException $e) {
}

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
                $role = 'staff'; // Enforced: staff and user are treated as the same in this context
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
                                INSERT INTO users (first_name, last_name, email, password_hash, role, department_id, user_number, is_active, created_at) 
                                VALUES (?, ?, ?, ?, ?, ?, ?, 1, NOW())
                            ");
                            $stmt->execute([$first_name, $last_name, $email, $password_hash, $role, $department_id, $user_number]);
                            $message = 'User account created successfully!';
                        }
                    } catch (PDOException $e) {
                        $error = 'Error creating account: ' . $e->getMessage();
                    }
                }
                break;

            case 'update':
                $user_id = (int)$_POST['user_id'];
                $first_name = trim($_POST['first_name']);
                $last_name = trim($_POST['last_name']);
                $email = trim($_POST['email']);
                $user_number = trim($_POST['user_number']) ?: null;
                $is_active = isset($_POST['is_active']) ? 1 : 0;

                try {
                    $stmt = $pdo->prepare("SELECT id, department_id FROM users WHERE id = ?");
                    $stmt->execute([$user_id]);
                    $existing = $stmt->fetch();
                    if (!$existing || $existing['department_id'] != $department_id) {
                        $error = 'Account not found or does not belong to your department.';
                    } else {
                        $stmt = $pdo->prepare("
                            UPDATE users 
                            SET first_name = ?, last_name = ?, email = ?, user_number = ?, is_active = ?, updated_at = NOW()
                            WHERE id = ? AND department_id = ?
                        ");
                        $stmt->execute([$first_name, $last_name, $email, $user_number, $is_active, $user_id, $department_id]);
                        $message = 'Account updated successfully!';
                    }
                } catch (PDOException $e) {
                    $error = 'Error updating account: ' . $e->getMessage();
                }
                break;

            case 'delete':
                $user_id = (int)$_POST['user_id'];
                try {
                    $stmt = $pdo->prepare("SELECT id, department_id FROM users WHERE id = ?");
                    $stmt->execute([$user_id]);
                    $existing = $stmt->fetch();
                    if (!$existing || $existing['department_id'] != $department_id) {
                        $error = 'Account not found or does not belong to your department.';
                    } else {
                        $stmt = $pdo->prepare("UPDATE users SET is_active = 0, updated_at = NOW() WHERE id = ? AND department_id = ?");
                        $stmt->execute([$user_id, $department_id]);
                        $message = 'Account deactivated successfully!';
                    }
                } catch (PDOException $e) {
                    $error = 'Error deactivating account: ' . $e->getMessage();
                }
                break;
        }
    }
}

// Get Smart Search parameter
$q = trim($_GET['q'] ?? '');
$search = '';
$status_filter = '';

if ($q !== '') {
    $parts = preg_split('/\s+/', $q);
    $free = [];
    foreach ($parts as $part) {
        if (strpos($part, ':') === false) {
            $free[] = $part;
            continue;
        }
        [$k, $v] = array_pad(explode(':', $part, 2), 2, '');
        $k = strtolower(trim($k));
        $v = strtolower(trim($v));
        if ($k === 'status') {
            if (in_array($v, ['active', 'inactive'], true)) $status_filter = $v;
            continue;
        }
        $free[] = $part;
    }
    $search = trim(implode(' ', $free));
}

// Build query conditions
$where_conditions = ["u.department_id = ?", "u.role IN ('staff', 'user')"];
$params = [$department_id];

if ($search) {
    $where_conditions[] = "(u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR u.user_number LIKE ?)";
    $search_param = "%$search%";
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
}

if ($status_filter) {
    $where_conditions[] = "u.is_active = ?";
    $params[] = ($status_filter == 'active') ? 1 : 0;
}

$where_clause = 'WHERE ' . implode(' AND ', $where_conditions);

// Get PERSONNEL list
$personnel_list = [];
try {
    $stmt = $pdo->prepare("
        SELECT u.*, d.name as department_name 
        FROM users u 
        LEFT JOIN departments d ON u.department_id = d.id 
        $where_clause
        ORDER BY u.role DESC, u.first_name, u.last_name
    ");
    $stmt->execute($params);
    $personnel_list = $stmt->fetchAll();
} catch (PDOException $e) {
    $personnel_list = [];
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Manage Users</title>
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
            transition: margin-left 0.3s ease;
            height: calc(100vh - var(--navbar-height));
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        @media (min-width: 992px) {
            .table-container {
                flex-grow: 1;
                overflow-y: auto;
                min-height: 0;
            }
        }

        @media (max-width: 991.98px) {
            .dashboard-content {
                margin-left: 0;
                padding: 1rem;
                height: auto;
                overflow-y: auto;
            }
        }

        .custom-scrollbar::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }

        .custom-scrollbar::-webkit-scrollbar-track {
            background: transparent;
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
            letter-spacing: 0.5px;
            color: #6c757d;
            border-bottom: 2px solid #f0f2f5;
            background-color: #f8f9fa;
            position: sticky;
            top: 0;
            z-index: 1;
        }

        .table-custom td {
            vertical-align: middle;
            border-bottom: 1px solid #f0f2f5;
            font-size: 0.875rem;
        }

        .table-custom tbody tr:hover {
            background-color: #f8f9fa;
        }

        .form-control,
        .form-select {
            border-radius: 0.5rem;
            font-size: 0.875rem;
            padding: 0.5rem 0.75rem;
        }

        .form-control:focus {
            box-shadow: 0 0 0 0.25rem rgba(90, 74, 209, 0.25);
            border-color: var(--primary-color);
        }

        .modal-content {
            border-radius: 1rem;
            border: none;
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.1);
        }

        .modal-header {
            border-bottom: 1px solid #f0f2f5;
            background-color: #f8f9fa;
            border-top-left-radius: 1rem;
            border-top-right-radius: 1rem;
        }
    </style>
</head>

<body>
    <?php include 'includes/top_nav.php'; ?>

    <div class="container-fluid p-0">
        <?php include 'includes/sidebar.php'; ?>

        <main class="dashboard-content">
            <!-- Header -->
            <div class="d-flex justify-content-between align-items-center mb-3 flex-shrink-0">
                <h1 class="h4 fw-bold text-dark mb-0 d-flex align-items-center">
                    <i class="fas fa-users-cog text-success me-2"></i> Manage Users
                </h1>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-success rounded-3 shadow-sm d-flex align-items-center fw-medium px-3" data-bs-toggle="modal" data-bs-target="#createStaffModal">
                        <i class="fas fa-plus me-1"></i> Add User
                    </button>
                    <button type="button" class="btn btn-sm btn-light rounded-3 shadow-sm border" onclick="location.reload()" title="Refresh">
                        <i class="fas fa-sync-alt text-secondary"></i>
                    </button>
                </div>
            </div>

            <!-- Notifications -->
            <?php if ($message): ?>
                <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm rounded-3 mb-3 flex-shrink-0">
                    <i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm rounded-3 mb-3 flex-shrink-0">
                    <i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($error); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- Smart Filter Card -->
            <div class="card border-0 shadow-sm mb-3 flex-shrink-0">
                <div class="card-body p-3">
                    <form method="GET" class="row g-2 align-items-center">
                        <div class="col-md-11">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light border-end-0 text-muted"><i class="fas fa-search"></i></span>
                                <input type="text" class="form-control border-start-0 ps-0" id="q" name="q"
                                    value="<?php echo htmlspecialchars($q); ?>"
                                    placeholder="Search by name, email, user ID, or filter by status (status:active)...">
                                <button class="btn btn-success px-4 fw-medium" type="submit">Filter Users</button>
                            </div>
                        </div>
                        <div class="col-md-1 d-flex">
                            <a href="staff.php" class="btn btn-sm btn-light border w-100 rounded-3 text-secondary d-flex align-items-center justify-content-center" title="Clear Filters" style="height: 31px;">
                                <i class="fas fa-times"></i>
                            </a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- User Table Container -->
            <div class="card border-0 shadow-sm flex-grow-1 d-flex flex-column min-vh-0">
                <div class="card-header bg-white border-bottom-0 pt-3 pb-2 px-4 flex-shrink-0">
                    <h6 class="fw-bold mb-0 text-dark">
                        Users <span class="badge bg-light text-secondary border ms-2 fw-normal"><?php echo count($personnel_list); ?> total</span>
                    </h6>
                </div>

                <div class="card-body p-0 d-flex flex-column min-vh-0">
                    <div class="table-container w-100 custom-scrollbar">
                        <table class="table table-custom mb-0">
                            <thead>
                                <tr>
                                    <th class="ps-4">Name</th>
                                    <th>Email</th>
                                    <th>User #</th>
                                    <th>Status</th>
                                    <th>Added</th>
                                    <th class="text-end pe-4">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($personnel_list)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center py-5">
                                            <i class="fas fa-user-friends fa-3x text-muted mb-3 opacity-50"></i>
                                            <p class="text-muted mb-0">No users found matching your search.</p>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($personnel_list as $member): ?>
                                        <tr>
                                            <td class="ps-4">
                                                <div class="d-flex align-items-center">
                                                    <div class="bg-success bg-opacity-10 rounded-circle d-flex align-items-center justify-content-center me-3" style="width: 36px; height: 36px;">
                                                        <i class="fas fa-user text-success"></i>
                                                    </div>
                                                    <div class="fw-bold text-dark"><?php echo htmlspecialchars($member['first_name'] . ' ' . $member['last_name']); ?></div>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="text-dark fw-medium"><?php echo htmlspecialchars($member['email']); ?></div>
                                            </td>
                                            <td><span class="badge bg-light text-dark border"><?php echo htmlspecialchars($member['user_number'] ?? 'N/A'); ?></span></td>
                                            <td>
                                                <span class="badge bg-<?php echo $member['is_active'] ? 'success' : 'secondary'; ?> rounded-pill">
                                                    <?php echo $member['is_active'] ? 'Active' : 'Inactive'; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="text-muted" style="font-size: 0.75rem;"><?php echo date('M j, Y', strtotime($member['created_at'])); ?></div>
                                            </td>
                                            <td class="text-end pe-4">
                                                <div class="btn-group btn-group-sm shadow-sm">
                                                    <button class="btn btn-light text-primary border" onclick='editStaff(<?php echo htmlspecialchars(json_encode($member), ENT_QUOTES, 'UTF-8'); ?>)' title="Edit">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <?php if ($member['id'] != $_SESSION['user_id'] && $member['is_active']): ?>
                                                        <button class="btn btn-light text-danger border" onclick="deactivateStaff(<?php echo $member['id']; ?>, '<?php echo htmlspecialchars(addslashes($member['first_name'] . ' ' . $member['last_name'])); ?>')" title="Deactivate">
                                                            <i class="fas fa-user-slash"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Create User Modal -->
    <div class="modal fade" id="createStaffModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content shadow">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold text-dark"><i class="fas fa-user-plus text-success me-2"></i>Add User</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-4">
                        <input type="hidden" name="action" value="create">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">First Name *</label>
                                <input type="text" class="form-control" name="first_name" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Last Name *</label>
                                <input type="text" class="form-control" name="last_name" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-bold">Email *</label>
                                <input type="email" class="form-control" name="email" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Password *</label>
                                <input type="password" class="form-control" name="password" required minlength="6">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">User Number / ID</label>
                                <input type="text" class="form-control" name="user_number" placeholder="Optional">
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-0 pt-0">
                        <button type="button" class="btn btn-light rounded-3 px-4" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success rounded-3 px-4 fw-bold shadow-sm">Save Account</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit User Modal -->
    <div class="modal fade" id="editStaffModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content shadow">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold text-dark"><i class="fas fa-user-edit text-primary me-2"></i>Edit User</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-4">
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="user_id" id="edit_user_id">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">First Name *</label>
                                <input type="text" class="form-control" id="edit_first_name" name="first_name" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Last Name *</label>
                                <input type="text" class="form-control" id="edit_last_name" name="last_name" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-bold">Email *</label>
                                <input type="email" class="form-control" id="edit_email" name="email" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">User Number / ID</label>
                                <input type="text" class="form-control" id="edit_user_number" name="user_number">
                            </div>
                            <div class="col-md-6 d-flex align-items-end">
                                <div class="form-check form-switch mb-1">
                                    <input class="form-check-input" type="checkbox" id="edit_is_active" name="is_active">
                                    <label class="form-check-label fw-medium ms-1" for="edit_is_active">Active Account</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-0 pt-0">
                        <button type="button" class="btn btn-light rounded-3 px-4" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary rounded-3 px-4 fw-bold shadow-sm">Update Account</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Deactivate Confirmation Modal -->
    <div class="modal fade" id="deactivateStaffModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content shadow">
                <form method="POST">
                    <div class="modal-body text-center p-4">
                        <div class="bg-danger bg-opacity-10 text-danger rounded-circle d-inline-flex align-items-center justify-content-center mb-3" style="width: 60px; height: 60px;">
                            <i class="fas fa-user-slash fa-2x"></i>
                        </div>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="user_id" id="deactivate_user_id">
                        <h6 class="fw-bold text-dark mb-2">Deactivate Account?</h6>
                        <p class="text-muted small">Are you sure you want to deactivate <strong id="deactivate_staff_name"></strong>?</p>
                        <div class="d-flex gap-2 mt-4">
                            <button type="button" class="btn btn-light rounded-3 w-100" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-danger rounded-3 w-100 fw-bold">Confirm</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Layout maintenance
            document.body.style.overflow = 'hidden';
            document.documentElement.style.overflow = 'hidden';

            // Smooth page transition effect
            document.body.style.opacity = '0';
            document.body.style.transition = 'opacity 0.3s ease-in-out';
            setTimeout(function() {
                document.body.style.opacity = '1';
            }, 50);
        });

        function editStaff(member) {
            document.getElementById('edit_user_id').value = member.id;
            document.getElementById('edit_first_name').value = member.first_name || '';
            document.getElementById('edit_last_name').value = member.last_name || '';
            document.getElementById('edit_email').value = member.email || '';
            document.getElementById('edit_user_number').value = member.user_number || '';
            document.getElementById('edit_is_active').checked = member.is_active == 1;
            new bootstrap.Modal(document.getElementById('editStaffModal')).show();
        }

        function deactivateStaff(id, name) {
            document.getElementById('deactivate_user_id').value = id;
            document.getElementById('deactivate_staff_name').textContent = name;
            new bootstrap.Modal(document.getElementById('deactivateStaffModal')).show();
        }
    </script>
</body>

</html>