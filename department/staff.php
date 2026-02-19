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
} catch (PDOException $e) {}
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
                                VALUES (?, ?, ?, ?, 'user', ?, ?, 1, NOW())
                            ");
                            $stmt->execute([$first_name, $last_name, $email, $password_hash, $department_id, $user_number]);
                            $message = 'User created successfully!';
                        }
                    } catch (PDOException $e) {
                        $error = 'Error creating staff: ' . $e->getMessage();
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
                        $error = 'Staff not found or does not belong to your department.';
                    } else {
                        $stmt = $pdo->prepare("
                            UPDATE users 
                            SET first_name = ?, last_name = ?, email = ?, user_number = ?, is_active = ?, updated_at = NOW()
                            WHERE id = ? AND department_id = ?
                        ");
                        $stmt->execute([$first_name, $last_name, $email, $user_number, $is_active, $user_id, $department_id]);
                        $message = 'Staff updated successfully!';
                    }
                } catch (PDOException $e) {
                    $error = 'Error updating staff: ' . $e->getMessage();
                }
                break;

            case 'delete':
                $user_id = (int)$_POST['user_id'];
                try {
                    $stmt = $pdo->prepare("SELECT id, department_id FROM users WHERE id = ?");
                    $stmt->execute([$user_id]);
                    $existing = $stmt->fetch();
                    if (!$existing || $existing['department_id'] != $department_id) {
                        $error = 'Staff not found or does not belong to your department.';
                    } else {
                        $stmt = $pdo->prepare("UPDATE users SET is_active = 0, updated_at = NOW() WHERE id = ? AND department_id = ?");
                        $stmt->execute([$user_id, $department_id]);
                        $message = 'Staff deactivated successfully!';
                    }
                } catch (PDOException $e) {
                    $error = 'Error deactivating staff: ' . $e->getMessage();
                }
                break;
        }
    }
}

// Get search filter
$search = trim($_GET['search'] ?? '');
$status_filter = $_GET['status'] ?? '';

$where_conditions = ["u.department_id = ?", "u.role = 'user'"];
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

// Get staff in this department
$staff_list = [];
try {
    $stmt = $pdo->prepare("
        SELECT u.*, d.name as department_name, c.name as campus_name 
        FROM users u 
        LEFT JOIN departments d ON u.department_id = d.id 
        LEFT JOIN campuses c ON u.campus_id = c.id
        $where_clause
        ORDER BY u.first_name, u.last_name
    ");
    $stmt->execute($params);
    $staff_list = $stmt->fetchAll();
} catch (PDOException $e) {
    $staff_list = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Staff - ServiceLink</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
    <?php include 'includes/top_nav.php'; ?>

    <div class="container-fluid p-0">
        <?php include 'includes/sidebar.php'; ?>

        <main class="dashboard-content">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">
                    <i class="fas fa-user-tie text-success me-2"></i>
                    Manage Staff
                </h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#createStaffModal">
                        <i class="fas fa-plus me-1"></i>
                        Create User
                    </button>
                </div>
            </div>

            <?php if ($message): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i>
                    <?php echo htmlspecialchars($message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-circle me-2"></i>
                    <?php echo htmlspecialchars($error); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body">
                    <form method="GET" class="row g-3">
                        <div class="col-md-9">
                            <label for="search" class="form-label">Search Staff</label>
                            <input type="text" class="form-control" id="search" name="search"
                                placeholder="Name, email, or user number..."
                                value="<?php echo htmlspecialchars($search); ?>">
                        </div>
                        <div class="col-md-2">
                            <label for="status" class="form-label">Status</label>
                            <select class="form-select" id="status" name="status">
                                <option value="">All</option>
                                <option value="active" <?php echo ($status_filter == 'active') ? 'selected' : ''; ?>>Active</option>
                                <option value="inactive" <?php echo ($status_filter == 'inactive') ? 'selected' : ''; ?>>Inactive</option>
                            </select>
                        </div>
                        <div class="col-md-1 d-flex align-items-end">
                            <button type="submit" class="btn btn-success w-100">
                                <i class="fas fa-search"></i>
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white border-0 d-flex justify-content-between align-items-center">
                    <h6 class="card-title mb-0">
                        <i class="fas fa-list text-success me-2"></i>
                        User List
                    </h6>
                    <small class="text-muted"><?php echo count($staff_list); ?> users found</small>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Email</th>
                                    <th>Campus</th>
                                    <th>User #</th>
                                    <th>Status</th>
                                    <th>Created</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($staff_list)): ?>
                                    <tr>
                                        <td colspan="7" class="text-center py-4">
                                            <i class="fas fa-user-tie fa-3x text-muted mb-3"></i>
                                            <p class="text-muted">
                                                <?php if ($search || $status_filter): ?>
                                                    No users found matching your search.
                                                <?php else: ?>
                                                    No users in your department yet. Click "Create User" to add users.
                                                <?php endif; ?>
                                            </p>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($staff_list as $staff): ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <div class="bg-success bg-opacity-10 rounded-circle d-flex align-items-center justify-content-center me-2" style="width: 35px; height: 35px;">
                                                    <i class="fas fa-user text-success"></i>
                                                </div>
                                                <?php echo htmlspecialchars($staff['first_name'] . ' ' . $staff['last_name']); ?>
                                            </div>
                                        </td>
                                        <td><?php echo htmlspecialchars($staff['email']); ?></td>
                                        <td><?php echo htmlspecialchars($staff['campus_name'] ?? 'N/A'); ?></td>
                                        <td><?php echo htmlspecialchars($staff['user_number'] ?? 'N/A'); ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo $staff['is_active'] ? 'success' : 'secondary'; ?>">
                                                <?php echo $staff['is_active'] ? 'Active' : 'Inactive'; ?>
                                            </span>
                                        </td>
                                        <td><?php echo date('M j, Y', strtotime($staff['created_at'])); ?></td>
                                        <td>
                                            <div class="btn-group btn-group-sm">
                                                <button class="btn btn-outline-primary" onclick="editStaff(<?php echo htmlspecialchars(json_encode($staff)); ?>)">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <?php if ($staff['id'] != $_SESSION['user_id'] && $staff['is_active']): ?>
                                                    <button class="btn btn-outline-danger" onclick="deactivateStaff(<?php echo $staff['id']; ?>, '<?php echo htmlspecialchars(addslashes($staff['first_name'] . ' ' . $staff['last_name'])); ?>')">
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

    <!-- Create Staff Modal -->
    <div class="modal fade" id="createStaffModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title">
                            <i class="fas fa-user-plus text-success me-2"></i>
                            Create User
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="action" value="create">
                        <div class="mb-3">
                            <label for="first_name" class="form-label">First Name *</label>
                            <input type="text" class="form-control" id="first_name" name="first_name" required>
                        </div>
                        <div class="mb-3">
                            <label for="last_name" class="form-label">Last Name *</label>
                            <input type="text" class="form-control" id="last_name" name="last_name" required>
                        </div>
                        <div class="mb-3">
                            <label for="email" class="form-label">Email *</label>
                            <input type="email" class="form-control" id="email" name="email" required>
                        </div>
                        <div class="mb-3">
                            <label for="password" class="form-label">Password *</label>
                            <input type="password" class="form-control" id="password" name="password" required minlength="6">
                        </div>
                        <div class="mb-3">
                            <label for="user_number" class="form-label">User Number / Employee ID</label>
                            <input type="text" class="form-control" id="user_number" name="user_number">
                        </div>
                        <p class="text-muted small mb-0">User will be assigned to your department (<?php echo htmlspecialchars($department_name); ?>).</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success">
                            <i class="fas fa-save me-1"></i>
                            Create User
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Staff Modal -->
    <div class="modal fade" id="editStaffModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title">
                            <i class="fas fa-user-edit text-primary me-2"></i>
                            Edit User
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="user_id" id="edit_user_id">
                        <div class="mb-3">
                            <label for="edit_first_name" class="form-label">First Name *</label>
                            <input type="text" class="form-control" id="edit_first_name" name="first_name" required>
                        </div>
                        <div class="mb-3">
                            <label for="edit_last_name" class="form-label">Last Name *</label>
                            <input type="text" class="form-control" id="edit_last_name" name="last_name" required>
                        </div>
                        <div class="mb-3">
                            <label for="edit_email" class="form-label">Email *</label>
                            <input type="email" class="form-control" id="edit_email" name="email" required>
                        </div>
                        <div class="mb-3">
                            <label for="edit_user_number" class="form-label">User Number / Employee ID</label>
                            <input type="text" class="form-control" id="edit_user_number" name="user_number">
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="edit_is_active" name="is_active">
                            <label class="form-check-label" for="edit_is_active">Active</label>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Deactivate Confirmation Modal -->
    <div class="modal fade" id="deactivateStaffModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title">Deactivate User</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="user_id" id="deactivate_user_id">
                        <p>Are you sure you want to deactivate <strong id="deactivate_staff_name"></strong>?</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">Deactivate</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function editStaff(staff) {
            document.getElementById('edit_user_id').value = staff.id;
            document.getElementById('edit_first_name').value = staff.first_name || '';
            document.getElementById('edit_last_name').value = staff.last_name || '';
            document.getElementById('edit_email').value = staff.email || '';
            document.getElementById('edit_user_number').value = staff.user_number || '';
            document.getElementById('edit_is_active').checked = staff.is_active == 1;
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
