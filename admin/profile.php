<?php
require_once '../config/session.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

// Check if user is admin
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] != 'admin') {
    header('Location: ../login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$message = '';
$error = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $first_name = trim($_POST['first_name']);
    $last_name = trim($_POST['last_name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone_number'] ?? '');
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    // Handle profile picture upload
    $profile_picture_path = null;
    if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] == UPLOAD_ERR_OK) {
        $upload_dir = '../uploads/profiles/';

        // Create directory if it doesn't exist
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }

        $file_info = pathinfo($_FILES['profile_picture']['name']);
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
        $file_extension = strtolower($file_info['extension']);

        if (in_array($file_extension, $allowed_extensions)) {
            // Check file size (max 5MB)
            if ($_FILES['profile_picture']['size'] <= 5 * 1024 * 1024) {
                $new_filename = 'profile_' . $user_id . '_' . time() . '.' . $file_extension;
                $upload_path = $upload_dir . $new_filename;

                if (move_uploaded_file($_FILES['profile_picture']['tmp_name'], $upload_path)) {
                    $profile_picture_path = 'uploads/profiles/' . $new_filename;

                    // Delete old profile picture if exists
                    $stmt = $pdo->prepare("SELECT profile_picture FROM users WHERE id = ?");
                    $stmt->execute([$user_id]);
                    $old_picture = $stmt->fetch()['profile_picture'];
                    if ($old_picture && file_exists('../' . $old_picture)) {
                        unlink('../' . $old_picture);
                    }
                } else {
                    $error = "Failed to upload profile picture.";
                }
            } else {
                $error = "Profile picture must be less than 5MB.";
            }
        } else {
            $error = "Profile picture must be a JPG, JPEG, PNG, or GIF file.";
        }
    }

    // Validate required fields
    if (empty($first_name) || empty($last_name) || empty($email)) {
        $error = "Please fill in all required fields.";
    } else {
        try {
            // Check if email is already taken by another user
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $stmt->execute([$email, $user_id]);
            if ($stmt->fetch()) {
                $error = "Email address is already taken by another user.";
            } else {
                // Prepare update query - use phone_number instead of phone
                $update_fields = "first_name = ?, last_name = ?, email = ?, phone_number = ?, updated_at = NOW()";
                $update_params = [$first_name, $last_name, $email, $phone];

                // Add profile picture to update if uploaded
                if ($profile_picture_path) {
                    $update_fields .= ", profile_picture = ?";
                    $update_params[] = $profile_picture_path;
                }

                $update_params[] = $user_id;

                // Update basic profile info
                $stmt = $pdo->prepare("UPDATE users SET {$update_fields} WHERE id = ?");
                $stmt->execute($update_params);

                // Update session data
                $_SESSION['user_name'] = $first_name . ' ' . $last_name;
                $_SESSION['user_email'] = $email;
                if ($profile_picture_path) {
                    $_SESSION['profile_picture'] = $profile_picture_path;
                }

                // Handle password change if provided
                if (!empty($current_password) && !empty($new_password)) {
                    // Verify current password
                    $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
                    $stmt->execute([$user_id]);
                    $user = $stmt->fetch();

                    if (!password_verify($current_password, $user['password_hash'])) {
                        $error = "Current password is incorrect.";
                    } elseif ($new_password !== $confirm_password) {
                        $error = "New passwords do not match.";
                    } elseif (strlen($new_password) < 6) {
                        $error = "New password must be at least 6 characters long.";
                    } else {
                        // Update password
                        $new_password_hash = password_hash($new_password, PASSWORD_DEFAULT);
                        $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
                        $stmt->execute([$new_password_hash, $user_id]);

                        if (!$error) {
                            $message = "Profile and password updated successfully!";
                        }
                    }
                } else {
                    if (!$error) {
                        $message = "Profile updated successfully!";
                    }
                }
            }
        } catch (PDOException $e) {
            $error = "Error updating profile: " . $e->getMessage();
        }
    }
}

// Get current user data
$user_data = [];
try {
    $stmt = $pdo->prepare("
        SELECT u.*, d.name as department_name, c.name as campus_name
        FROM users u 
        LEFT JOIN departments d ON u.department_id = d.id 
        LEFT JOIN campuses c ON u.campus_id = c.id
        WHERE u.id = ?
    ");
    $stmt->execute([$user_id]);
    $user_data = $stmt->fetch();
} catch (PDOException $e) {
    $error = "Error loading profile data: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile Settings - ServiceLink Admin</title>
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

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--bg-color);
            margin: 0;
            padding: 0;
            overflow-x: hidden;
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
        }

        /* Desktop specific styles for non-scrollable body, inner scrolling */
        @media (min-width: 992px) {
            body {
                overflow: hidden;
                height: 100vh;
            }

            .dashboard-content {
                height: calc(100vh - var(--navbar-height));
                overflow: hidden;
                display: flex;
                flex-direction: column;
            }

            .scrollable-wrapper {
                flex-grow: 1;
                overflow-y: auto;
                min-height: 0;
                padding-right: 4px;
            }
        }

        @media (max-width: 991.98px) {
            .dashboard-content {
                margin-left: 0;
                padding: 1rem;
                height: auto;
            }

            .scrollable-wrapper {
                overflow-y: visible;
            }
        }

        /* Custom scrollbar */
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

        .custom-scrollbar::-webkit-scrollbar-thumb:hover {
            background: rgba(0, 0, 0, 0.2);
        }

        .card {
            border-radius: 0.75rem;
            border: none;
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.04);
        }

        .card-header {
            background-color: transparent;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            padding: 1.25rem 1.5rem;
        }

        .card-body {
            padding: 1.5rem;
        }

        .form-control,
        .form-select {
            border-radius: 0.5rem;
            border: 1px solid #dee2e6;
            font-size: 0.875rem;
            padding: 0.6rem 0.75rem;
        }

        .form-control:focus,
        .form-select:focus {
            box-shadow: 0 0 0 0.25rem rgba(90, 74, 209, 0.25);
            border-color: var(--primary-color);
        }

        .profile-img-container {
            position: relative;
            display: inline-block;
        }
    </style>
</head>

<body>
    <?php include '../includes/top_nav.php'; ?>

    <div class="container-fluid p-0">
        <?php include '../includes/sidebar.php'; ?>

        <main class="dashboard-content">

            <!-- Header (Fixed) -->
            <div class="d-flex justify-content-between align-items-center mb-3 flex-shrink-0">
                <h1 class="h4 fw-bold text-dark mb-0 d-flex align-items-center">
                    <i class="fas fa-user-cog text-success me-2"></i>
                    Profile Settings
                </h1>
            </div>

            <!-- Messages (Fixed) -->
            <?php if ($message): ?>
                <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm rounded-3 flex-shrink-0" role="alert">
                    <i class="fas fa-check-circle me-2"></i>
                    <?php echo htmlspecialchars($message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm rounded-3 flex-shrink-0" role="alert">
                    <i class="fas fa-exclamation-circle me-2"></i>
                    <?php echo htmlspecialchars($error); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- Scrollable Area -->
            <div class="scrollable-wrapper custom-scrollbar pb-3">
                <div class="row g-4">
                    <!-- Profile Picture Upload Section -->
                    <div class="col-lg-4 col-md-5">
                        <div class="card h-100 shadow-sm border-0">
                            <div class="card-header bg-white">
                                <h6 class="mb-0 fw-bold text-dark d-flex align-items-center">
                                    <i class="fas fa-camera text-primary me-2"></i>
                                    Profile Picture
                                </h6>
                            </div>
                            <div class="card-body text-center d-flex flex-column align-items-center justify-content-center">
                                <form method="POST" enctype="multipart/form-data" id="profilePictureForm" class="w-100">
                                    <!-- Current Profile Picture Display -->
                                    <div class="mb-4 profile-img-container">
                                        <?php if (isset($user_data['profile_picture']) && $user_data['profile_picture']): ?>
                                            <img src="../<?php echo htmlspecialchars($user_data['profile_picture']); ?>"
                                                alt="Profile Picture" class="rounded-circle shadow-sm"
                                                style="width: 140px; height: 140px; object-fit: cover; border: 4px solid #fff;" id="currentProfilePic">
                                        <?php else: ?>
                                            <div class="bg-success bg-opacity-10 rounded-circle d-inline-flex align-items-center justify-content-center shadow-sm"
                                                style="width: 140px; height: 140px; border: 4px solid #fff;" id="defaultProfilePic">
                                                <i class="fas fa-user fa-4x text-success"></i>
                                            </div>
                                        <?php endif; ?>
                                    </div>

                                    <!-- File Upload Input -->
                                    <div class="mb-4 text-start">
                                        <label for="profile_picture" class="form-label text-muted small fw-semibold mb-1">Choose Image</label>
                                        <input type="file" class="form-control form-control-sm" id="profile_picture" name="profile_picture"
                                            accept="image/jpeg,image/jpg,image/png,image/gif">
                                        <div class="form-text mt-2 small">
                                            <i class="fas fa-info-circle me-1"></i>
                                            JPG, PNG, GIF formats only (Max: 5MB)
                                        </div>
                                    </div>

                                    <!-- Upload Button -->
                                    <button type="submit" class="btn btn-primary w-100 rounded-3 shadow-sm fw-medium">
                                        <i class="fas fa-upload me-2"></i> Upload Picture
                                    </button>

                                    <!-- Hidden fields to maintain other form data -->
                                    <input type="hidden" name="first_name" value="<?php echo htmlspecialchars($user_data['first_name'] ?? ''); ?>">
                                    <input type="hidden" name="last_name" value="<?php echo htmlspecialchars($user_data['last_name'] ?? ''); ?>">
                                    <input type="hidden" name="email" value="<?php echo htmlspecialchars($user_data['email'] ?? ''); ?>">
                                    <input type="hidden" name="phone" value="<?php echo htmlspecialchars($user_data['phone_number'] ?? ''); ?>">
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- Personal Information and Account Summary Section -->
                    <div class="col-lg-8 col-md-7 d-flex flex-column gap-4">

                        <!-- Account Summary Card (Moved top) -->
                        <div class="card shadow-sm border-0 flex-shrink-0">
                            <div class="card-body">
                                <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="bg-success bg-opacity-10 rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                                            <i class="fas fa-shield-alt fa-lg text-success"></i>
                                        </div>
                                        <div>
                                            <h6 class="mb-0 fw-bold text-dark"><?php echo htmlspecialchars($user_data['first_name'] . ' ' . $user_data['last_name']); ?></h6>
                                            <div class="text-muted small">System Administrator • Active</div>
                                        </div>
                                    </div>
                                    <div class="d-flex gap-4">
                                        <div class="text-end">
                                            <div class="text-muted small mb-1" style="font-size: 0.7rem; text-transform: uppercase; font-weight: 600;">User ID</div>
                                            <div class="fw-medium text-dark">#<?php echo $user_data['id']; ?></div>
                                        </div>
                                        <div class="text-end">
                                            <div class="text-muted small mb-1" style="font-size: 0.7rem; text-transform: uppercase; font-weight: 600;">Member Since</div>
                                            <div class="fw-medium text-dark"><?php echo date('M j, Y', strtotime($user_data['created_at'] ?? '')); ?></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Personal Information Form -->
                        <div class="card shadow-sm border-0 flex-grow-1">
                            <div class="card-header bg-white">
                                <h6 class="mb-0 fw-bold text-dark d-flex align-items-center">
                                    <i class="fas fa-user-edit text-success me-2"></i>
                                    Update Information
                                </h6>
                            </div>
                            <div class="card-body">
                                <form method="POST" id="profileInfoForm">
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label for="first_name" class="form-label text-muted small fw-semibold mb-1">First Name <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control" id="first_name" name="first_name"
                                                value="<?php echo htmlspecialchars($user_data['first_name'] ?? ''); ?>" required>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="last_name" class="form-label text-muted small fw-semibold mb-1">Last Name <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control" id="last_name" name="last_name"
                                                value="<?php echo htmlspecialchars($user_data['last_name'] ?? ''); ?>" required>
                                        </div>

                                        <div class="col-md-6">
                                            <label for="email" class="form-label text-muted small fw-semibold mb-1">Email Address <span class="text-danger">*</span></label>
                                            <input type="email" class="form-control" id="email" name="email"
                                                value="<?php echo htmlspecialchars($user_data['email'] ?? ''); ?>" required>
                                        </div>

                                        <div class="col-md-6">
                                            <label for="phone" class="form-label text-muted small fw-semibold mb-1">Phone Number</label>
                                            <input type="tel" class="form-control" id="phone" name="phone_number"
                                                value="<?php echo htmlspecialchars($user_data['phone_number'] ?? ''); ?>">
                                        </div>

                                        <div class="col-12 mt-4">
                                            <h6 class="fw-bold text-dark mb-3 border-bottom pb-2">
                                                <i class="fas fa-lock text-warning me-2"></i> Change Password <span class="text-muted fw-normal" style="font-size: 0.8rem;">(Leave blank to keep current)</span>
                                            </h6>
                                        </div>

                                        <div class="col-12">
                                            <label for="current_password" class="form-label text-muted small fw-semibold mb-1">Current Password</label>
                                            <input type="password" class="form-control" id="current_password" name="current_password" placeholder="Enter current password">
                                        </div>

                                        <div class="col-md-6">
                                            <label for="new_password" class="form-label text-muted small fw-semibold mb-1">New Password</label>
                                            <input type="password" class="form-control" id="new_password" name="new_password" placeholder="Enter new password">
                                        </div>
                                        <div class="col-md-6">
                                            <label for="confirm_password" class="form-label text-muted small fw-semibold mb-1">Confirm New Password</label>
                                            <input type="password" class="form-control" id="confirm_password" name="confirm_password" placeholder="Confirm new password">
                                        </div>
                                    </div>

                                    <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                                        <a href="dashboard.php" class="btn btn-light border shadow-sm rounded-3 px-4 fw-medium text-secondary">
                                            Cancel
                                        </a>
                                        <button type="submit" class="btn btn-success shadow-sm rounded-3 px-4 fw-medium">
                                            <i class="fas fa-save me-2"></i> Save Changes
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Prevent body from scrolling
            document.body.style.overflow = 'hidden';
            document.documentElement.style.overflow = 'hidden';

            // Smooth page transition effect
            document.body.style.opacity = '0';
            document.body.style.transition = 'opacity 0.3s ease-in-out';
            setTimeout(function() {
                document.body.style.opacity = '1';
            }, 50);
        });

        // Smooth navigation effect for links
        document.querySelectorAll('a[href]').forEach(link => {
            link.addEventListener('click', function(e) {
                if (this.href && !this.href.includes('#') && !this.target) {
                    e.preventDefault();
                    document.body.style.opacity = '0.7';
                    setTimeout(() => {
                        window.location.href = this.href;
                    }, 150);
                }
            });
        });

        // Password confirmation validation
        document.getElementById('confirm_password').addEventListener('input', function() {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = this.value;

            if (newPassword !== confirmPassword) {
                this.setCustomValidity('Passwords do not match');
            } else {
                this.setCustomValidity('');
            }
        });
    </script>
</body>

</html>