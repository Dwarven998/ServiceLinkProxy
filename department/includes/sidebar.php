<?php
// Get current page for active menu highlighting
$current_page = basename($_SERVER['PHP_SELF']);
$current_dir = basename(dirname($_SERVER['PHP_SELF']));
?>

<nav id="sidebarMenu" class="dashboard-sidebar">
    <div class="pt-3 pb-5">
        <!-- User Profile Section -->
        <div class="text-center mb-4 p-4 border-bottom border-light">
            <div class="mb-3 position-relative d-inline-block">
                <?php
                // Get user profile picture from database
                $profile_picture = null;
                try {
                    $stmt = $pdo->prepare("SELECT profile_picture FROM users WHERE id = ?");
                    $stmt->execute([$_SESSION['user_id']]);
                    $user = $stmt->fetch();
                    $profile_picture = $user['profile_picture'] ?? null;
                } catch (PDOException $e) {
                    // Fallback to session if database fails
                    $profile_picture = $_SESSION['profile_picture'] ?? null;
                }

                if ($profile_picture && file_exists('../uploads/profiles/' . $profile_picture)): ?>
                    <img src="../uploads/profiles/<?php echo htmlspecialchars($profile_picture); ?>"
                        alt="Profile" class="rounded-circle shadow-sm"
                        style="width: 70px; height: 70px; object-fit: cover; border: 3px solid #fff;">
                <?php else: ?>
                    <div class="bg-light rounded-circle d-inline-flex align-items-center justify-content-center shadow-sm"
                        style="width: 70px; height: 70px; border: 3px solid #fff;">
                        <i class="fas fa-user-cog fa-2x text-secondary"></i>
                    </div>
                <?php endif; ?>
            </div>
            <h6 class="text-dark fw-bold mb-1"><?php echo htmlspecialchars($_SESSION['user_name']); ?></h6>
            <small class="text-muted fw-medium badge bg-light text-secondary border mt-1 px-2 py-1">Department Admin</small>
        </div>

        <!-- Navigation Menu -->
        <ul class="nav flex-column sidebar-nav">
            <!-- Dashboard -->
            <li class="nav-item">
                <a class="nav-link <?php echo ($current_page == 'dashboard.php') ? 'active' : ''; ?>" href="dashboard.php">
                    <i class="fas fa-tachometer-alt me-2"></i>
                    Dashboard
                </a>
            </li>

            <!-- Tickets -->
            <li class="nav-item">
                <a class="nav-link <?php echo ($current_page == 'tickets.php') ? 'active' : ''; ?>" href="tickets.php">
                    <i class="fas fa-ticket-alt me-2"></i>
                    Tickets
                    <?php
                    try {
                        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM tickets WHERE department_id = ? AND status = 'new'");
                        $stmt->execute([$_SESSION['department_id']]);
                        $new_count = (int)$stmt->fetch()['count'];

                        $stmt = $pdo->prepare("SELECT AVG(TIMESTAMPDIFF(DAY, created_at, resolved_at)) as avg_days FROM tickets WHERE department_id = ? AND resolved_at IS NOT NULL");
                        $stmt->execute([$_SESSION['department_id']]);
                        $row = $stmt->fetch();
                        $avg_days = $row && $row['avg_days'] !== null ? round($row['avg_days']) : null;

                        if ($new_count > 0) echo '<span class="badge bg-danger ms-auto rounded-pill">' . $new_count . '</span>';
                        if ($avg_days !== null) echo ' <small class="text-muted ms-1" style="font-size: 0.75rem;">(~' . $avg_days . 'd)</small>';
                    } catch (PDOException $e) {
                    }
                    ?>
                </a>
            </li>

            <!-- Divider -->
            <hr class="my-3 mx-4 text-secondary opacity-25">

            <!-- Reports -->
            <li class="nav-item">
                <a class="nav-link <?php echo ($current_page == 'reports.php') ? 'active' : ''; ?>" href="reports.php">
                    <i class="fas fa-chart-bar me-2"></i>
                    Reports
                </a>
            </li>

            <!-- Department Management -->
            <li class="nav-item">
                <a class="nav-link <?php echo ($current_page == 'staff.php') ? 'active' : ''; ?>" href="staff.php">
                    <i class="fas fa-user-tie me-2"></i>
                    Manage Staff
                </a>
            </li>

            <!-- Profile -->
            <li class="nav-item">
                <a class="nav-link <?php echo ($current_page == 'profile.php') ? 'active' : ''; ?>" href="profile.php">
                    <i class="fas fa-user-cog me-2"></i>
                    Profile Settings
                </a>
            </li>

            <!-- Divider -->
            <hr class="my-3 mx-4 text-secondary opacity-25">

            <!-- Logout -->
            <li class="nav-item">
                <a class="nav-link text-danger" href="../logout.php" onclick="return confirm('Are you sure you want to logout?')">
                    <i class="fas fa-sign-out-alt me-2"></i>
                    Logout
                </a>
            </li>
        </ul>

        <!-- Department Status -->
        <div class="mt-4 p-3 bg-light border border-light rounded-4 mx-3 shadow-sm">
            <h6 class="text-dark fw-bold mb-2 d-flex align-items-center">
                <i class="fas fa-building text-success me-2"></i>
                Dept. Status
            </h6>
            <div class="small text-muted fw-medium lh-lg">
                <?php
                try {
                    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM tickets WHERE department_id = ? AND DATE(created_at) = CURDATE()");
                    $stmt->execute([$_SESSION['department_id']]);
                    $today_tickets = $stmt->fetch()['total'];

                    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM tickets WHERE department_id = ? AND status IN ('new', 'pending', 'assigned', 'in_progress', 'on_hold', 'reopen')");
                    $stmt->execute([$_SESSION['department_id']]);
                    $active_tickets = $stmt->fetch()['total'];

                    echo "<div class='d-flex justify-content-between'><span>Today's Tickets:</span> <span class='text-dark fw-bold'>{$today_tickets}</span></div>";
                    echo "<div class='d-flex justify-content-between'><span>Active Tickets:</span> <span class='text-dark fw-bold'>{$active_tickets}</span></div>";
                } catch (PDOException $e) {
                    echo "<span class='text-danger'>Status unavailable</span>";
                }
                ?>
            </div>
        </div>
    </div>
</nav>

<style>
    /* UI Enhancements for Sidebar Links */
    .sidebar-nav .nav-link {
        color: #6c757d;
        border-radius: 0.5rem;
        margin: 0.25rem 1rem;
        padding: 0.75rem 1rem;
        font-weight: 500;
        transition: all 0.2s ease;
        display: flex;
        align-items: center;
    }

    .sidebar-nav .nav-link i {
        width: 24px;
        text-align: center;
        font-size: 1.1rem;
    }

    .sidebar-nav .nav-link:hover {
        background-color: #f8f9fa;
        color: #5a4ad1;
        /* Primary color to match dashboard */
    }

    .sidebar-nav .nav-link.active {
        background-color: rgba(90, 74, 209, 0.08);
        color: #5a4ad1;
        font-weight: 600;
    }

    .sidebar-nav .nav-link.text-danger:hover {
        background-color: rgba(220, 53, 69, 0.08);
        color: #dc3545 !important;
    }

    /* Force mobile sidebar behavior */
    @media (max-width: 768px) {
        #sidebarMenu {
            position: fixed !important;
            top: 60px !important;
            left: 0 !important;
            width: 280px !important;
            height: calc(100vh - 60px) !important;
            transform: translateX(-100%) !important;
            transition: transform 0.3s ease !important;
            z-index: 1040 !important;
            overflow-y: auto !important;
            display: block !important;
        }

        #sidebarMenu.show {
            transform: translateX(0) !important;
        }

        .dashboard-content {
            margin-left: 0 !important;
            width: 100% !important;
        }
    }

    /* Desktop sidebar styles */
    @media (min-width: 769px) {
        #sidebarMenu {
            position: fixed !important;
            top: 70px !important;
            left: 0 !important;
            width: 260px !important;
            height: calc(100vh - 70px) !important;
            transform: translateX(0) !important;
            z-index: 1040 !important;
            overflow-y: auto !important;
            display: block !important;
        }

        .dashboard-content {
            margin-left: 260px !important;
            padding-top: 90px !important;
            padding-left: 30px !important;
            padding-right: 30px !important;
            padding-bottom: 30px !important;
        }
    }

    /* Custom Scrollbar for Sidebar */
    #sidebarMenu::-webkit-scrollbar {
        width: 6px;
    }

    #sidebarMenu::-webkit-scrollbar-track {
        background: transparent;
    }

    #sidebarMenu::-webkit-scrollbar-thumb {
        background: rgba(0, 0, 0, 0.1);
        border-radius: 10px;
    }

    #sidebarMenu::-webkit-scrollbar-thumb:hover {
        background: rgba(0, 0, 0, 0.2);
    }
</style>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const sidebar = document.getElementById('sidebarMenu');
        if (sidebar) {
            // Restore sidebar scroll position
            setTimeout(function() {
                const savedScrollPosition = localStorage.getItem('sidebarScrollPosition');
                if (savedScrollPosition && !isNaN(savedScrollPosition)) {
                    sidebar.style.scrollBehavior = 'auto';
                    sidebar.scrollTop = parseInt(savedScrollPosition);
                    setTimeout(() => {
                        sidebar.style.scrollBehavior = 'smooth';
                    }, 50);
                }
            }, 100);

            // Save sidebar scroll position when scrolling
            let scrollTimeout;
            sidebar.addEventListener('scroll', function() {
                clearTimeout(scrollTimeout);
                scrollTimeout = setTimeout(function() {
                    localStorage.setItem('sidebarScrollPosition', sidebar.scrollTop);
                }, 150);
            });

            // Handle nav links
            const navLinks = sidebar.querySelectorAll('.nav-link');
            navLinks.forEach(link => {
                link.addEventListener('click', function(e) {
                    if (!this.closest('form')) {
                        localStorage.setItem('sidebarScrollPosition', sidebar.scrollTop);
                    }
                    if (window.innerWidth <= 768) {
                        sidebar.classList.remove('show');
                        const overlay = document.querySelector('.sidebar-overlay');
                        if (overlay) overlay.classList.remove('show');
                    }
                });
            });
        }
    });
</script>