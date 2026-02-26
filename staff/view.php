<?php
require_once '../config/session.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

// Check if user is staff
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] != 'staff') {
    header('Location: ../login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'];
$ticket_id = $_GET['id'] ?? null;

if (!$ticket_id) {
    header('Location: tickets.php');
    exit;
}

// Get ticket details - Strictly scoped to tickets REQUESTED by this user
$ticket = null;
try {
    $stmt = $pdo->prepare("
        SELECT t.*, sc.name as category_name, ssc.name as subcategory_name, d.name as department_name,
               l.name as location_name, l.building, l.floor, l.room, c.name as campus_name,
               CONCAT(staff.first_name, ' ', staff.last_name) as assigned_staff_name,
               staff.email as assigned_staff_email, staff.profile_picture as staff_profile
        FROM tickets t 
        LEFT JOIN service_categories sc ON t.category_id = sc.id
        LEFT JOIN service_subcategories ssc ON t.subcategory_id = ssc.id
        LEFT JOIN departments d ON t.department_id = d.id
        LEFT JOIN locations l ON t.location_id = l.id
        LEFT JOIN campuses c ON l.campus_id = c.id
        LEFT JOIN users staff ON t.assigned_to = staff.id
        WHERE t.id = ? AND t.requester_id = ?
    ");
    $stmt->execute([$ticket_id, $user_id]);
    $ticket = $stmt->fetch();

    if (!$ticket) {
        // Redirect if ticket doesn't belong to requester
        header('Location: tickets.php');
        exit;
    }
} catch (PDOException $e) {
    header('Location: tickets.php');
    exit;
}

// Get initial attachments submitted by the user
$attachments = [];
try {
    $stmt = $pdo->prepare("SELECT ta.* FROM ticket_attachments ta WHERE ta.ticket_id = ? AND ta.uploaded_by = ? ORDER BY ta.created_at ASC");
    $stmt->execute([$ticket_id, $user_id]);
    $attachments = $stmt->fetchAll();
} catch (PDOException $e) {
    $attachments = [];
}

// Get proof of work attachments submitted by handling personnel
$proof_attachments = [];
try {
    $stmt = $pdo->prepare("SELECT ta.*, CONCAT(u.first_name, ' ', u.last_name) as uploaded_by_name FROM ticket_attachments ta LEFT JOIN users u ON ta.uploaded_by = u.id WHERE ta.ticket_id = ? AND ta.uploaded_by != ? ORDER BY ta.created_at DESC");
    $stmt->execute([$ticket_id, $user_id]);
    $proof_attachments = $stmt->fetchAll();
} catch (PDOException $e) {
    $proof_attachments = [];
}

// Get public comments
$comments = [];
try {
    $stmt = $pdo->prepare("SELECT tc.*, CONCAT(u.first_name, ' ', u.last_name) as user_name, u.role as user_role, u.profile_picture FROM ticket_comments tc JOIN users u ON tc.user_id = u.id WHERE tc.ticket_id = ? AND tc.is_internal = 0 ORDER BY tc.created_at ASC");
    $stmt->execute([$ticket_id]);
    $comments = $stmt->fetchAll();
} catch (PDOException $e) {
    $comments = [];
}

// Handle user response
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['comment'])) {
    $comment = trim($_POST['comment']);
    if (!empty($comment)) {
        try {
            $stmt = $pdo->prepare("INSERT INTO ticket_comments (ticket_id, user_id, comment, is_internal, created_at) VALUES (?, ?, ?, 0, NOW())");
            $stmt->execute([$ticket_id, $user_id, $comment]);
            header("Location: view.php?id=$ticket_id");
            exit;
        } catch (PDOException $e) {
            $error = "Error adding comment: " . $e->getMessage();
        }
    }
}

// Calculate visual progress
$progress_steps = ['new' => 10, 'pending' => 30, 'assigned' => 50, 'in_progress' => 70, 'resolved' => 90, 'closed' => 100];
$current_progress = $progress_steps[$ticket['status']] ?? 0;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Request #<?php echo htmlspecialchars($ticket['ticket_number']); ?> - ServiceLink</title>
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
        }

        body {
            font-family: 'Inter', sans-serif;
            margin: 0;
            padding: 0;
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

        .scrollable-area {
            flex-grow: 1;
            overflow-y: auto;
            min-height: 0;
            padding-right: 5px;
        }

        .custom-scrollbar::-webkit-scrollbar {
            width: 5px;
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

        .comment-bubble {
            background: #fff;
            border-radius: 1rem;
            padding: 1rem;
            margin-bottom: 1rem;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.02);
            max-width: 80%;
        }

        .comment-bubble.own {
            background: #f0fdf4;
            margin-left: auto;
            border: 1px solid #dcfce7;
        }

        .comment-meta {
            font-size: 0.7rem;
            color: #6c757d;
            margin-top: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .progress-track {
            height: 8px;
            background-color: #e9ecef;
            border-radius: 10px;
            margin: 20px 0;
            position: relative;
        }

        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #198754, #20c997);
            border-radius: 10px;
            transition: width 0.6s ease;
        }

        @media (max-width: 991.98px) {
            .dashboard-content {
                margin-left: 0;
            }
        }
    </style>
</head>

<body>
    <?php include 'includes/top_nav.php'; ?>
    <div class="container-fluid p-0">
        <?php include 'includes/sidebar.php'; ?>
        <main class="dashboard-content">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-shrink-0">
                <h1 class="h4 fw-bold text-dark mb-0 d-flex align-items-center">
                    <i class="fas fa-file-invoice text-success me-2"></i> Request Status
                </h1>
                <div class="d-flex gap-2">
                    <button onclick="window.print()" class="btn btn-sm btn-light border rounded-3 px-3"><i class="fas fa-print me-1"></i> Print</button>
                    <a href="tickets.php" class="btn btn-sm btn-light border rounded-3 px-3">Back</a>
                </div>
            </div>

            <div class="scrollable-area custom-scrollbar">
                <!-- Status Tracker -->
                <div class="card shadow-sm mb-4">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h6 class="fw-bold text-dark mb-0 small text-uppercase" style="letter-spacing: 0.5px;">Current Tracking</h6>
                            <span class="badge bg-<?php echo getStatusColor($ticket['status']); ?> rounded-pill px-3"><?php echo ucfirst(str_replace('_', ' ', $ticket['status'])); ?></span>
                        </div>
                        <div class="progress-track">
                            <div class="progress-fill" style="width: <?php echo $current_progress; ?>%;"></div>
                        </div>
                        <div class="d-flex justify-content-between small text-muted fw-medium" style="font-size: 0.7rem;"><span>SUBMITTED</span><span>PROCESSING</span><span>RESOLVED</span></div>
                    </div>
                </div>

                <div class="row g-4">
                    <div class="col-lg-8">
                        <!-- Details Card -->
                        <div class="card shadow-sm mb-4">
                            <div class="card-body p-4">
                                <h4 class="fw-bold text-dark mb-2"><?php echo htmlspecialchars($ticket['title']); ?></h4>
                                <div class="text-muted small border-bottom pb-3 mb-3">Ticket ID: <strong>#<?php echo htmlspecialchars($ticket['ticket_number']); ?></strong></div>
                                <h6 class="text-muted small fw-bold text-uppercase mb-2">My Description</h6>
                                <p class="text-dark lh-base small mb-4" style="white-space: pre-wrap;"><?php echo htmlspecialchars($ticket['description']); ?></p>
                                <div class="row g-3 p-3 bg-light rounded-3 border small">
                                    <div class="col-md-4">
                                        <div class="text-muted fw-bold">Campus</div>
                                        <div><?php echo htmlspecialchars($ticket['campus_name'] ?: 'N/A'); ?></div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="text-muted fw-bold">Location</div>
                                        <div><?php echo htmlspecialchars($ticket['location_name'] ?: 'N/A'); ?></div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="text-muted fw-bold">Department</div>
                                        <div><?php echo htmlspecialchars($ticket['department_name'] ?: 'N/A'); ?></div>
                                    </div>
                                </div>
                                <?php if ($ticket['resolution']): ?>
                                    <div class="alert alert-success mt-4 mb-0 border-0 bg-success bg-opacity-10">
                                        <h6 class="alert-heading fw-bold small"><i class="fas fa-check-circle me-2"></i>Support Resolution</h6>
                                        <p class="mb-0 small"><?php echo nl2br(htmlspecialchars($ticket['resolution'])); ?></p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Attachments -->
                        <?php if (!empty($attachments) || !empty($proof_attachments)): ?>
                            <div class="card shadow-sm mb-4">
                                <div class="card-header bg-white py-3 border-0">
                                    <h6 class="mb-0 fw-bold small text-muted text-uppercase">Associated Files</h6>
                                </div>
                                <div class="card-body p-4 pt-0">
                                    <div class="row g-3">
                                        <?php foreach (array_merge($attachments, $proof_attachments) as $att): ?>
                                            <div class="col-sm-4 col-md-3">
                                                <div class="card h-100 border bg-light text-center p-2 rounded-3" onclick="showImageModal('../<?php echo htmlspecialchars($att['file_path']); ?>', '<?php echo htmlspecialchars($att['original_filename']); ?>')" style="cursor: pointer;">
                                                    <?php if ($att['attachment_type'] == 'image'): ?><img src="../<?php echo htmlspecialchars($att['file_path']); ?>" class="img-fluid rounded mb-2" style="height: 60px; object-fit: cover;">
                                                    <?php else: ?><i class="fas fa-file-alt fa-2x text-muted mb-2 pt-2"></i><?php endif; ?>
                                                    <div class="small text-truncate text-dark fw-medium" style="font-size: 0.6rem;"><?php echo htmlspecialchars($att['original_filename']); ?></div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Thread -->
                        <div class="card shadow-sm">
                            <div class="card-header bg-white py-3 border-0">
                                <h6 class="mb-0 fw-bold small text-muted text-uppercase">Conversation History</h6>
                            </div>
                            <div class="card-body bg-light bg-opacity-50 p-4">
                                <div class="comments-container">
                                    <?php if (empty($comments)): ?><p class="text-center text-muted small py-3">No messages yet.</p>
                                        <?php else: foreach ($comments as $comment): $is_own = $comment['user_id'] == $user_id; ?>
                                            <div class="comment-bubble <?php echo $is_own ? 'own' : ''; ?>">
                                                <div class="text-dark small lh-base"><?php echo nl2br(htmlspecialchars($comment['comment'])); ?></div>
                                                <div class="comment-meta"><?php if (!$is_own): ?><strong>Support Staff</strong><?php endif; ?><span><?php echo timeAgo($comment['created_at']); ?></span></div>
                                            </div>
                                    <?php endforeach;
                                    endif; ?>
                                </div>
                                <form method="POST" class="mt-4 pt-3 border-top"><textarea class="form-control mb-2" name="comment" rows="2" placeholder="Send a message to support..." required></textarea>
                                    <div class="text-end"><button type="submit" class="btn btn-sm btn-primary px-4 rounded-pill">Send Message</button></div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-4">
                        <!-- Tech Info -->
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-white">
                                <h6 class="mb-0 fw-bold small text-muted text-uppercase">Assigned Personnel</h6>
                            </div>
                            <div class="card-body text-center p-4">
                                <?php if ($ticket['assigned_staff_name']): ?>
                                    <div class="mb-3">
                                        <?php if ($ticket['staff_profile']): ?><img src="../<?php echo htmlspecialchars($ticket['staff_profile']); ?>" class="rounded-circle shadow-sm" style="width: 70px; height: 70px; object-fit: cover;">
                                        <?php else: ?><div class="bg-primary bg-opacity-10 text-primary rounded-circle d-inline-flex align-items-center justify-content-center shadow-sm" style="width: 70px; height: 70px;"><i class="fas fa-user-tie fa-2x"></i></div><?php endif; ?>
                                    </div>
                                    <h6 class="fw-bold text-dark mb-1 small"><?php echo htmlspecialchars($ticket['assigned_staff_name']); ?></h6>
                                    <p class="text-muted extra-small mb-0"><?php echo htmlspecialchars($ticket['assigned_staff_email']); ?></p>
                                <?php else: ?>
                                    <div class="py-3 text-center">
                                        <div class="bg-warning bg-opacity-10 text-warning rounded-circle d-inline-flex align-items-center justify-content-center mb-3" style="width: 60px; height: 60px;"><i class="fas fa-user-clock fa-2x"></i></div>
                                        <h6 class="fw-bold text-dark mb-1 small">Awaiting Handler</h6>
                                        <p class="text-muted extra-small">Your request will be assigned shortly.</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Metadata -->
                        <div class="card shadow-sm mb-4">
                            <div class="card-body p-4">
                                <h6 class="fw-bold text-dark mb-3 border-bottom pb-2 small text-uppercase" style="font-size: 0.65rem;">Request Metadata</h6>
                                <div class="text-start extra-small" style="font-size: 0.75rem;">
                                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Category:</span><span class="fw-medium"><?php echo htmlspecialchars($ticket['category_name'] ?: 'General'); ?></span></div>
                                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Priority:</span><span class="text-<?php echo getPriorityColor($ticket['priority']); ?> fw-bold"><?php echo strtoupper($ticket['priority']); ?></span></div>
                                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Resolution:</span><span><?php echo ucfirst($ticket['resolution_type'] ?? 'Standard'); ?></span></div>
                                    <div class="d-flex justify-content-between"><span class="text-muted">Activity:</span><span><?php echo timeAgo($ticket['updated_at']); ?></span></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
    <div class="modal fade" id="imageModal" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0">
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title" id="imageModalTitle"></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center pt-0"><img id="imageModalImg" src="" class="img-fluid rounded shadow-sm"></div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function showImageModal(src, title) {
            document.getElementById('imageModalImg').src = src;
            document.getElementById('imageModalTitle').textContent = title;
            new bootstrap.Modal(document.getElementById('imageModal')).show();
        }
        document.addEventListener('DOMContentLoaded', () => {
            document.body.style.opacity = '1';
        });
    </script>
</body>

</html>