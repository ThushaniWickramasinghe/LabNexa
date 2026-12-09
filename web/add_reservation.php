
<?php
include 'dashboard_header.php';
include 'dashboard_sidebar.php';

$equipmentId = $_GET['equipment'] ?? '';
?>

<h2 class="page-heading">Request a Reservation</h2>
<p class="page-subtitle">Complete the details below to request laboratory equipment.</p>

<div class="content-card">

    <form action="#" method="post" onsubmit="return validateReservation()">

        <div class="row g-3">

            <div class="col-md-12">
                <label class="form-label">Select Equipment</label>
                <select name="equipment_id" class="form-select" required>
                    <option value="">Choose equipment</option>
                    <option value="1" <?= $equipmentId == '1' ? 'selected' : ''; ?>>Digital Oscilloscope</option>
                    <option value="2" <?= $equipmentId == '2' ? 'selected' : ''; ?>>Digital Microscope</option>
                    <option value="3" <?= $equipmentId == '3' ? 'selected' : ''; ?>>3D Printer</option>
                    <option value="4" <?= $equipmentId == '4' ? 'selected' : ''; ?>>Laboratory Computer</option>
                </select>
            </div>

            <div class="col-md-6">
                <label class="form-label">Borrow Date</label>
                <input type="date" name="borrow_date" id="borrowDate"
                       class="form-control" required>
            </div>

            <div class="col-md-6">
                <label class="form-label">Expected Return Date</label>
                <input type="date" name="return_date" id="returnDate"
                       class="form-control" required>
            </div>

            <div class="col-md-6">
                <label class="form-label">Start Time</label>
                <input type="time" name="start_time" class="form-control" required>
            </div>

            <div class="col-md-6">
                <label class="form-label">End Time</label>
                <input type="time" name="end_time" class="form-control" required>
            </div>

            <div class="col-md-12">
                <label class="form-label">Research Purpose</label>
                <textarea name="purpose" class="form-control" rows="4"
                          placeholder="Explain why you need this equipment..."
                          required></textarea>
            </div>

            <div class="col-md-12">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox"
                           id="agree" required>
                    <label class="form-check-label" for="agree">
                        I agree to follow the laboratory equipment usage guidelines.
                    </label>
                </div>
            </div>

            <div class="col-md-12">
                <button type="submit" class="btn btn-labnexa">
                    Submit Reservation Request
                </button>

                <a href="browse_equipment.php" class="btn btn-outline-secondary ms-2">
                    Cancel
                </a>
            </div>

        </div>
    </form>

</div>

<script>
function validateReservation() {
    const borrow = document.getElementById("borrowDate").value;
    const returned = document.getElementById("returnDate").value;

    if (returned < borrow) {
        alert("Return date cannot be earlier than the borrow date.");
        return false;
    }

    alert("This is a demonstration form. Database submission has not been connected yet.");
    return false;
}
</script>

<?php include 'dashboard_footer.php'; ?>
