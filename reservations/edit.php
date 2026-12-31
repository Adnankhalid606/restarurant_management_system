<?php

require_once "../config/database.php";
require_once "../includes/role.php";
require_once "../includes/reservation-service.php";

requireRole(["admin", "waiter"]);

$id = (int) ($_GET["id"] ?? 0);
if ($id <= 0) {
    $_SESSION["error"] = "Record not found or invalid identifier.";
    header("Location: index.php");
    exit;
}

$sql = "SELECT *
        FROM reservations
        WHERE id = ?";

$stmt = mysqli_prepare($conn, $sql);

mysqli_stmt_bind_param(
    $stmt,
    "i",
    $id
);

mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

$reservation = mysqli_fetch_assoc($result);

if (!$reservation) {
    $_SESSION["error"] = "Record not found or invalid identifier.";
    header("Location: index.php");
    exit;
}

$customers = mysqli_query(
    $conn,
    "SELECT id, name
     FROM customers
     ORDER BY name ASC"
);

$tables = mysqli_query(
    $conn,
    "SELECT id, table_number, capacity
     FROM restaurant_tables
     ORDER BY table_number ASC"
);

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!verify_csrf_token()) {
        csrf_failure_response();
    }

    $error = save_reservation($conn, $reservation);
    if ($error === "") {
        $_SESSION["flash_success"] = "Reservation #" . $id . " was updated.";
        header("Location: index.php");
        exit;
    }
}

$page_title = "Edit Reservation #" . $id;
$active_menu = "reservations";

require_once "../includes/header.php";

$selected_cust = $_POST["customer_id"] ?? $reservation["customer_id"];
$selected_tbl = $_POST["table_id"] ?? $reservation["table_id"];
$selected_date = $_POST["reservation_date"] ?? $reservation["reservation_date"];
$selected_start = $_POST["reservation_time"] ?? $reservation["reservation_time"];
$selected_end = $_POST["reservation_end_time"] ?? $reservation["reservation_end_time"];
$selected_guests = $_POST["guests"] ?? $reservation["guests"];
$selected_status = $_POST["status"] ?? $reservation["status"];
?>

<!-- Page Header Bar -->
<div class="page-header-bar">
    <div>
        <h2 class="page-header-title">Edit Reservation #<?php echo $id; ?></h2>
        <p class="page-header-subtitle">Modify schedule, guest count, or change table allocation</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="view.php?id=<?php echo $id; ?>" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left"></i>
            <span>View Details</span>
        </a>
        <a href="index.php" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-list-ul"></i>
            <span>All Bookings</span>
        </a>
    </div>
</div>

<div class="row justify-content-center">
    <div class="col-12 col-lg-8">
        <?php if ($error !== "") { ?>
            <div class="alert alert-danger d-flex align-items-center mb-4 shadow-sm" role="alert">
                <i class="bi bi-exclamation-triangle-fill fs-5 me-2 flex-shrink-0"></i>
                <div>
                    <strong>Update Error:</strong> <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            </div>
        <?php } ?>

        <div class="pos-card shadow-sm">
            <div class="pos-card-header bg-light d-flex align-items-center justify-content-between">
                <span class="pos-card-title">
                    <i class="bi bi-pencil-square text-primary me-2"></i>Modify Reservation Record
                </span>
                <span class="badge bg-white text-muted border">Ref #<?php echo $id; ?></span>
            </div>
            <div class="pos-card-body p-4">
                <form method="POST">
                    <?php echo csrf_field(); ?>
                    <!-- Section 1: Customer & Table Assignment -->
                    <h6 class="text-uppercase text-muted fw-bold small mb-3 border-bottom pb-2">
                        1. Guest &amp; Seating Assignment
                    </h6>
                    <div class="row g-3 mb-4">
                        <div class="col-12 col-md-6">
                            <label for="customerId" class="form-label pos-form-label">
                                Customer <span class="text-danger">*</span>
                            </label>
                            <select name="customer_id" id="customerId" class="form-select pos-form-control py-2" required>
                                <?php 
                                mysqli_data_seek($customers, 0);
                                while ($customer = mysqli_fetch_assoc($customers)) { 
                                    $selected = ($customer["id"] == $selected_cust) ? "selected" : "";
                                ?>
                                    <option value="<?php echo $customer["id"]; ?>" <?php echo $selected; ?>>
                                        <?php echo htmlspecialchars($customer["name"], ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php } ?>
                            </select>
                            <div class="form-text text-muted small">Registered customer contact.</div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="tableId" class="form-label pos-form-label">
                                Table Allocation <span class="text-danger">*</span>
                            </label>
                            <select name="table_id" id="tableId" class="form-select pos-form-control py-2" required>
                                <?php 
                                mysqli_data_seek($tables, 0);
                                while ($table = mysqli_fetch_assoc($tables)) { 
                                    $selected = ($table["id"] == $selected_tbl) ? "selected" : "";
                                ?>
                                    <option value="<?php echo $table["id"]; ?>" <?php echo $selected; ?>>
                                        Table <?php echo htmlspecialchars($table["table_number"], ENT_QUOTES, 'UTF-8'); ?> (Max <?php echo htmlspecialchars($table["capacity"], ENT_QUOTES, 'UTF-8'); ?> Seats)
                                    </option>
                                <?php } ?>
                            </select>
                            <div class="form-text text-muted small">Party size must not exceed capacity.</div>
                        </div>
                    </div>

                    <!-- Section 2: Date, Time & Party Size -->
                    <h6 class="text-uppercase text-muted fw-bold small mb-3 border-bottom pb-2">
                        2. Schedule &amp; Party Size
                    </h6>
                    <div class="row g-3 mb-4">
                        <div class="col-12 col-md-4">
                            <label for="reservationDate" class="form-label pos-form-label">
                                Reservation Date <span class="text-danger">*</span>
                            </label>
                            <input
                                type="date"
                                class="form-control pos-form-control py-2"
                                id="reservationDate"
                                name="reservation_date"
                                value="<?php echo htmlspecialchars($selected_date, ENT_QUOTES, 'UTF-8'); ?>"
                                required
                            >
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="reservationTime" class="form-label pos-form-label">
                                Start Time <span class="text-danger">*</span>
                            </label>
                            <input
                                type="time"
                                class="form-control pos-form-control py-2"
                                id="reservationTime"
                                name="reservation_time"
                                value="<?php echo htmlspecialchars($selected_start, ENT_QUOTES, 'UTF-8'); ?>"
                                required
                            >
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="reservationEndTime" class="form-label pos-form-label">
                                End Time <span class="text-danger">*</span>
                            </label>
                            <input
                                type="time"
                                class="form-control pos-form-control py-2"
                                id="reservationEndTime"
                                name="reservation_end_time"
                                value="<?php echo htmlspecialchars($selected_end, ENT_QUOTES, 'UTF-8'); ?>"
                                required
                            >
                            <div class="form-text text-muted small">For a booking past midnight enter the next day's time, e.g. 01:00.</div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="guestsCount" class="form-label pos-form-label">
                                Number of Guests <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text bg-light border-end-0">
                                    <i class="bi bi-people text-muted"></i>
                                </span>
                                <input
                                    type="number"
                                    class="form-control pos-form-control border-start-0 py-2"
                                    id="guestsCount"
                                    name="guests"
                                    value="<?php echo htmlspecialchars($selected_guests, ENT_QUOTES, 'UTF-8'); ?>"
                                    min="1"
                                    required
                                >
                            </div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="reservationStatus" class="form-label pos-form-label">
                                Booking Status <span class="text-danger">*</span>
                            </label>
                            <select name="status" id="reservationStatus" class="form-select pos-form-control py-2">
                                <option value="pending" <?php if ($selected_status === 'pending') echo 'selected'; ?>>
                                    Pending (Awaiting Confirmation)
                                </option>
                                <option value="confirmed" <?php if ($selected_status === 'confirmed') echo 'selected'; ?>>
                                    Confirmed (Locked for Seating)
                                </option>
                                <option value="completed" <?php if ($selected_status === 'completed') echo 'selected'; ?>>
                                    Completed (Guest Finished)
                                </option>
                                <option value="cancelled" <?php if ($selected_status === 'cancelled') echo 'selected'; ?>>
                                    Cancelled (Released)
                                </option>
                            </select>
                        </div>
                    </div>

                    <!-- Actions -->
                    <div class="d-flex align-items-center justify-content-between pt-3 border-top">
                        <?php if (($_SESSION['role'] ?? '') === 'admin') { ?>
                            <button type="submit" form="deleteReservationForm" class="btn btn-outline-danger px-3 d-inline-flex align-items-center gap-1">
                                <i class="bi bi-trash"></i>
                                <span>Delete</span>
                            </button>
                        <?php } else { ?>
                            <div></div>
                        <?php } ?>
                        <div class="d-flex align-items-center gap-2">
                            <a href="view.php?id=<?php echo $id; ?>" class="btn btn-outline-secondary px-3">
                                Cancel
                            </a>
                            <button type="submit" class="btn btn-primary px-4 d-inline-flex align-items-center gap-1 shadow-sm">
                                <i class="bi bi-check-lg"></i>
                                <span>Update Reservation</span>
                            </button>
                        </div>
                    </div>
                </form>

                <?php if (($_SESSION['role'] ?? '') === 'admin') { ?>
                    <form id="deleteReservationForm" method="POST" action="delete.php" class="d-none" onsubmit="return confirm('Are you sure you want to permanently delete reservation #<?php echo $id; ?>?');">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="id" value="<?php echo $id; ?>">
                    </form>
                <?php } ?>
            </div>
        </div>
    </div>
</div>

<?php

require_once "../includes/footer.php";

?>