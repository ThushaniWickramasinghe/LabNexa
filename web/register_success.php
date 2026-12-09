
<?php
session_start();
include 'header.php';
?>

<style>

/* ======================================
   LABNEXA REGISTRATION SUCCESS PAGE
====================================== */

body {
    background: #f0f5fa;
}

.success-section {
    min-height: calc(100vh - 85px);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px 15px;
    background: #f0f5fa;
}

.success-card {
    width: 100%;
    max-width: 650px;
    background: #ffffff;
    border: 1px solid #e3edf6;
    border-radius: 18px;
    padding: 45px 35px;
    text-align: center;
    box-shadow: 0 8px 30px rgba(16, 42, 67, 0.08);
}

/* Success icon */

.success-icon {
    width: 85px;
    height: 85px;
    margin: 0 auto 22px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #e4f4eb;
    color: #198754;
    border-radius: 50%;
    font-size: 42px;
}

/* Heading */

.success-card h2 {
    color: #12345a;
    font-size: 30px;
    font-weight: 800;
    margin-bottom: 12px;
}

.success-description {
    color: #64748b;
    font-size: 15px;
    line-height: 1.7;
    margin-bottom: 28px;
}

/* Registration number */

.registration-number-box {
    background: #edf6ff;
    border: 1px dashed #1685d9;
    border-radius: 12px;
    padding: 20px;
    margin: 25px 0;
}

.registration-number-box p {
    color: #64748b;
    font-size: 13px;
    margin-bottom: 8px;
}

.registration-number {
    color: #12345a;
    font-size: 25px;
    font-weight: 800;
    letter-spacing: 1px;
    overflow-wrap: anywhere;
}

/* Verification note */

.verification-note {
    background: #f8fafc;
    border-radius: 8px;
    padding: 14px;
    color: #64748b;
    font-size: 13px;
    margin-bottom: 25px;
}

.verification-note i {
    color: #1769aa;
    margin-right: 6px;
}

/* Button */

.success-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    padding: 12px 28px;
    background: linear-gradient(110deg, #12345a, #1769aa);
    color: #ffffff;
    border-radius: 8px;
    font-size: 14px;
    font-weight: 700;
    text-decoration: none;
    transition: 0.3s;
}

.success-button:hover {
    color: #ffffff;
    background: linear-gradient(110deg, #0b263f, #10558e);
    transform: translateY(-2px);
    box-shadow: 0 6px 15px rgba(18, 52, 90, 0.2);
}

/* Responsive */

@media (max-width: 576px) {

    .success-card {
        padding: 35px 20px;
    }

    .success-card h2 {
        font-size: 25px;
    }

    .registration-number {
        font-size: 21px;
    }

}

</style>


<script>
document.addEventListener("DOMContentLoaded", function () {

    if (typeof Swal !== "undefined") {
        Swal.fire({
            position: "top-end",
            icon: "success",
            title: "Your registration has been saved",
            showConfirmButton: false,
            timer: 1500
        });
    }

});
</script>


<main id="main">

    <section class="success-section">

        <div class="success-card">

            <!-- Success Icon -->

            <div class="success-icon">
                <i class="bi bi-check-lg"></i>
            </div>


            <!-- Success Message -->

            <h2>Congratulations!</h2>

            <p class="success-description">
                Your LabNexa account has been successfully created.
                You can now use your registration details to access
                the laboratory equipment reservation system.
            </p>


            <!-- Registration Number -->

            <div class="registration-number-box">

                <p>Your Registration Number</p>

                <div class="registration-number">
                    <?= htmlspecialchars($_SESSION['RNO'] ?? 'Not available', ENT_QUOTES, 'UTF-8'); ?>
                </div>

            </div>


            <!-- Verification Information -->

            <div class="verification-note">

                <i class="bi bi-envelope-check"></i>

                Please check your registered email address
                for the account verification instructions.

            </div>


            <!-- Login Button -->

            <a href="login.php" class="success-button">

                <i class="bi bi-box-arrow-in-right"></i>

                Go to Login

            </a>

        </div>

    </section>

</main>

