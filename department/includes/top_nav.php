<?php
// Top Navigation Bar Template for Department Admin
// Usage: include this file in any department page that needs the top navigation

// Determine base path for assets and links
$current_dir = basename(dirname($_SERVER['PHP_SELF']));
$base_path = '';
if ($current_dir == 'admin' || $current_dir == 'department' || $current_dir == 'staff' || $current_dir == 'student') {
    $base_path = '../';
}

// Get user profile picture directly from database (simplified approach)
$user_profile_picture = null;
if (isset($pdo) && isset($_SESSION['user_id'])) {
    try {
        $stmt = $pdo->prepare("SELECT profile_picture FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($result && !empty($result['profile_picture'])) {
            $user_profile_picture = $result['profile_picture'];
        }
    } catch (Exception $e) {
        // Silently fail and use default icon
        $user_profile_picture = null;
    }
}
?>

<!-- Top Navigation Bar -->
<nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm" style="border-bottom: 1px solid #e5e7eb;">
    <div class="container-fluid">
       
        <a class="navbar-brand d-flex align-items-center"
            href="<?php echo $base_path; ?>dashboard.php"
            style="font-weight: 700; font-size: 1.25rem; font-family: 'Inter', sans-serif; color: #101828;">

            <i class="fas fa-cubes fa-lg me-2" style="color: #5a4ad1;"></i>
            <span>ServiceLink</span>
        </a>

        <!-- Mobile Menu Toggle Button -->
        <button class="mobile-menu-toggle d-md-none border-0 bg-transparent" onclick="toggleSidebar()">
            <i class="fas fa-bars fa-lg text-muted"></i>
        </button>

        <!-- Desktop User Dropdown -->
        <div class="navbar-nav ms-auto d-none d-md-flex align-items-center">
            <div class="nav-item dropdown">
                <a class="nav-link dropdown-toggle d-flex align-items-center text-dark" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <?php if (!empty($user_profile_picture) && file_exists($base_path . $user_profile_picture)): ?>
                        <!-- Profile Image with Brand Purple Border -->
                        <img src="<?php echo $base_path . htmlspecialchars($user_profile_picture); ?>"
                            alt="Profile" class="rounded-circle me-2"
                            style="width: 40px; height: 40px; object-fit: cover; border: 2px solid #5a4ad1;">
                    <?php else: ?>
                        <!-- Default Icon with Brand Purple Background -->
                        <div class="rounded-circle me-2 d-flex align-items-center justify-content-center"
                            style="width: 40px; height: 40px; background-color: #5a4ad1;">
                            <i class="fas fa-user text-white"></i>
                        </div>
                    <?php endif; ?>
                    <span style="font-family: 'Inter', sans-serif; font-weight: 500;"><?php echo htmlspecialchars($_SESSION['user_name']); ?></span>
                </a>
                <ul class="dropdown-menu dropdown-menu-end shadow border-0" aria-labelledby="userDropdown" style="border-radius: 8px; margin-top: 10px;">
                    <li>
                        <a class="dropdown-item py-2" href="<?php echo ($current_dir == 'department') ? 'profile.php' : 'department/profile.php'; ?>">
                            <i class="fas fa-user me-2" style="color: #5a4ad1;"></i>
                            Profile
                        </a>
                    </li>
                    <li>
                        <hr class="dropdown-divider">
                    </li>
                    <li>
                        <a class="dropdown-item py-2 text-danger" href="<?php echo $base_path; ?>logout.php">
                            <i class="fas fa-sign-out-alt me-2"></i>
                            Logout
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</nav>

<!-- Sidebar Overlay for Mobile -->
<div class="sidebar-overlay" onclick="toggleSidebar()"></div>