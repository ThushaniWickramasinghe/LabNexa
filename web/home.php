
<?php
include_once '../function.php';

$db = dbConn();

// Retrieve approved feedback
$sql = "SELECT * FROM feedbacks WHERE is_approved = 1 ORDER BY date DESC";
$result = $db->query($sql);

// Include common header and navigation
include_once 'header.php';
?>

<style>

/* GENERAL */

html {
    scroll-behavior: smooth;
    scroll-padding-top: 100px;
}

body {
    padding-top: 85px;
    font-family: "Open Sans", sans-serif;
    color: #444;
}

.section-padding {
    padding: 80px 0;
}

.section-label {
    color: #1685d9;
    font-size: 14px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1.5px;
    margin-bottom: 12px;
}

.section-title {
    color: #12345a;
    font-size: 32px;
    font-weight: 750;
    margin-bottom: 15px;
}

.section-description {
    color: #64748b;
    max-width: 650px;
    margin: auto;
    line-height: 1.7;
}


/* HERO SECTION */

.labnexa-hero {
    background: linear-gradient(120deg, #102a43, #173f63);
    padding: 65px 0;
    overflow: hidden;
}

.labnexa-hero-content {
    padding: 20px 10px 20px 0;
}

.labnexa-label {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    background: rgba(255, 255, 255, 0.12);
    color: #8bcaff;
    padding: 10px 16px;
    border-radius: 30px;
    font-size: 13px;
    font-weight: 700;
    margin-bottom: 25px;
}

.labnexa-hero h1 {
    color: #ffffff;
    font-size: 48px;
    line-height: 1.2;
    font-weight: 800;
    margin-bottom: 22px;
}

.labnexa-hero h1 span {
    color: #55b5ff;
}

.labnexa-hero-content > p {
    color: #d2e2f0;
    font-size: 16px;
    line-height: 1.9;
    margin-bottom: 28px;
    max-width: 540px;
}

.hero-buttons {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
}

.labnexa-primary-btn,
.labnexa-secondary-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 13px 24px;
    border-radius: 7px;
    text-decoration: none;
    font-size: 14px;
    font-weight: 700;
    transition: 0.3s;
}

.labnexa-primary-btn {
    background: #1685d9;
    color: #ffffff;
    border: 2px solid #1685d9;
}

.labnexa-primary-btn:hover {
    background: #0871bd;
    border-color: #0871bd;
    color: #ffffff;
    transform: translateY(-2px);
}

.labnexa-secondary-btn {
    background: transparent;
    color: #ffffff;
    border: 2px solid #8bcaff;
}

.labnexa-secondary-btn:hover {
    background: #1685d9;
    border-color: #1685d9;
    color: #ffffff;
}

.labnexa-hero-image {
    position: relative;
    padding: 10px;
}

.labnexa-hero-image img {
    width: 100%;
    height: 390px;
    object-fit: cover;
    border-radius: 18px;
    box-shadow: 0 15px 35px rgba(0, 0, 0, 0.25);
}

.image-caption {
    position: absolute;
    bottom: 30px;
    left: 30px;
    right: 30px;
    display: flex;
    align-items: center;
    gap: 15px;
    background: rgba(255, 255, 255, 0.96);
    padding: 16px 20px;
    border-radius: 10px;
    box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
}

.image-caption > i {
    color: #1685d9;
    font-size: 30px;
}

.image-caption strong {
    display: block;
    color: #12345a;
    font-size: 14px;
}

.image-caption small {
    display: block;
    color: #64748b;
    font-size: 12px;
    margin-top: 3px;
}


/* ABOUT SECTION */

.labnexa-about {
    background: #ffffff;
}

.about-image {
    padding: 10px;
}

.about-image img {
    width: 100%;
    height: 370px;
    object-fit: cover;
    border-radius: 15px;
}

.about-content {
    padding: 20px 15px 20px 35px;
}

.about-content h2 {
    color: #12345a;
    font-size: 32px;
    line-height: 1.3;
    font-weight: 750;
    margin-bottom: 20px;
}

.about-content p {
    color: #64748b;
    font-size: 15px;
    line-height: 1.9;
    margin-bottom: 15px;
}

.about-point {
    display: flex;
    align-items: center;
    gap: 12px;
    color: #334155;
    font-size: 15px;
    font-weight: 600;
    margin-top: 16px;
}

.about-point i {
    color: #1685d9;
    font-size: 19px;
}


/* FEATURES SECTION */

.labnexa-features {
    background: #12345a;
}

.labnexa-features .section-label,
.labnexa-features .section-title {
    color: #ffffff;
}

.labnexa-features .section-description {
    color: #d2e2f0;
}

.feature-card {
    height: 100%;
    padding: 32px 25px;
    background: #ffffff;
    border-radius: 12px;
    border: 1px solid #edf2f7;
    box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
    transition: 0.3s;
}

.feature-card:hover {
    transform: translateY(-7px);
    box-shadow: 0 12px 28px rgba(0, 0, 0, 0.18);
}

.feature-icon {
    width: 58px;
    height: 58px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #e5f2fc;
    color: #1769aa;
    border-radius: 12px;
    font-size: 27px;
    margin-bottom: 22px;
}

.feature-card h5 {
    color: #12345a;
    font-size: 18px;
    font-weight: 750;
    margin-bottom: 13px;
}

.feature-card p {
    color: #64748b;
    font-size: 14px;
    line-height: 1.8;
    margin-bottom: 0;
}


/* EQUIPMENT SECTION */

.labnexa-equipment {
    background: #ffffff;
}

.equipment-card {
    height: 100%;
    background: #ffffff;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 5px 20px rgba(16, 42, 67, 0.08);
    transition: 0.3s;
}

.equipment-card:hover {
    transform: translateY(-6px);
    box-shadow: 0 12px 25px rgba(16, 42, 67, 0.12);
}

.equipment-card img {
    width: 100%;
    height: 205px;
    object-fit: cover;
}

.equipment-card-content {
    padding: 22px;
}

.equipment-card-content h5 {
    color: #12345a;
    font-size: 17px;
    font-weight: 750;
    margin-bottom: 10px;
}

.equipment-card-content p {
    color: #64748b;
    font-size: 14px;
    line-height: 1.7;
    margin-bottom: 0;
}


/* HOW IT WORKS SECTION */

.labnexa-steps {
    background: #12345a;
}

.labnexa-steps .section-label,
.labnexa-steps .section-title {
    color: #ffffff;
}

.labnexa-steps .section-description {
    color: #d2e2f0;
}

.step-card {
    height: 100%;
    text-align: center;
    padding: 30px 20px;
    background: #ffffff;
    border-radius: 12px;
    box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
    transition: 0.3s;
}

.step-card:hover {
    transform: translateY(-5px);
}

.step-number {
    width: 65px;
    height: 65px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 20px;
    border-radius: 50%;
    background: #1769aa;
    color: #ffffff;
    font-size: 23px;
    font-weight: 800;
}

.step-card h5 {
    color: #12345a;
    font-size: 18px;
    font-weight: 750;
    margin-bottom: 12px;
}

.step-card p {
    color: #64748b;
    font-size: 14px;
    line-height: 1.8;
    margin-bottom: 0;
}


/* FEEDBACK SECTION */

.labnexa-feedback {
    background: #eaf2f9;
}

.feedback-card {
    height: 100%;
    padding: 25px;
    background: #ffffff;
    border-radius: 12px;
    border-left: 4px solid #1685d9;
    box-shadow: 0 5px 18px rgba(16, 42, 67, 0.06);
}

.quote-icon {
    color: #1685d9;
    font-size: 30px;
    margin-bottom: 10px;
}

.feedback-card p {
    color: #475569;
    font-size: 14px;
    line-height: 1.8;
    margin-bottom: 18px;
}

.feedback-card h6 {
    color: #12345a;
    font-weight: 750;
    margin-bottom: 0;
}

.feedback-form {
    padding: 35px;
    background: #ffffff;
    border-radius: 14px;
    border: 1px solid #e5edf5;
    box-shadow: 0 5px 20px rgba(16, 42, 67, 0.05);
}

.feedback-form label {
    display: block;
    color: #334155;
    font-size: 14px;
    font-weight: 600;
    margin-bottom: 8px;
}

.feedback-form .form-control {
    padding: 12px 14px;
    border: 1px solid #dbe4ee;
    border-radius: 7px;
    font-size: 14px;
}

.feedback-form .form-control:focus {
    border-color: #1685d9;
    box-shadow: 0 0 0 3px rgba(22, 133, 217, 0.1);
}

.feedback-submit {
    background: #1769aa;
    color: #ffffff;
    border: none;
    border-radius: 7px;
    padding: 12px 23px;
    font-size: 14px;
    font-weight: 700;
    transition: 0.3s;
}

.feedback-submit:hover {
    background: #10558e;
}


/* CALL TO ACTION */

.labnexa-cta {
    padding: 65px 20px;
    text-align: center;
    color: #ffffff;
    background: linear-gradient(110deg, #102a43, #1769aa);
}

.labnexa-cta h2 {
    font-size: 30px;
    font-weight: 750;
    margin-bottom: 15px;
}

.labnexa-cta p {
    color: #e2e8f0;
    max-width: 650px;
    margin: 0 auto 25px;
    line-height: 1.8;
}

.labnexa-cta .labnexa-primary-btn {
    background: #ffffff;
    color: #1769aa;
    border-color: #ffffff;
}

.labnexa-cta .labnexa-primary-btn:hover {
    background: #eaf4fc;
    border-color: #eaf4fc;
}


/* FOOTER */

.labnexa-footer {
    background: #0b1f33;
    color: #cbd5e1;
    padding: 50px 0 20px;
}

.footer-brand {
    color: #ffffff;
    font-size: 30px;
    font-weight: 800;
    letter-spacing: -1px;
    margin-bottom: 15px;
}

.footer-brand span {
    color: #1685d9;
}

.labnexa-footer p {
    color: #bdcbd9;
    font-size: 14px;
    line-height: 1.9;
    max-width: 400px;
}

.labnexa-footer h6 {
    color: #ffffff;
    font-size: 16px;
    font-weight: 700;
    margin-bottom: 20px;
}

.labnexa-footer a {
    display: block;
    color: #bdcbd9;
    font-size: 14px;
    text-decoration: none;
    margin-bottom: 12px;
    transition: 0.3s;
}

.labnexa-footer a:hover {
    color: #1685d9;
    padding-left: 4px;
}

.footer-bottom {
    border-top: 1px solid rgba(255,255,255,0.12);
    margin-top: 30px;
    padding-top: 20px;
    text-align: center;
    font-size: 13px;
    color: #94a3b8;
}


/* RESPONSIVE DESIGN */

@media (max-width: 991px) {

    .labnexa-hero h1 {
        font-size: 40px;
    }

    .about-content {
        padding: 30px 10px;
    }

}

@media (max-width: 767px) {

    .section-padding {
        padding: 55px 0;
    }

    .labnexa-hero {
        padding: 45px 0;
    }

    .labnexa-hero h1 {
        font-size: 34px;
    }

    .labnexa-hero-image img {
        height: 280px;
    }

    .image-caption {
        left: 20px;
        right: 20px;
        bottom: 20px;
    }

    .about-content h2 {
        font-size: 27px;
    }

    .section-title {
        font-size: 27px;
    }

    .feedback-form {
        padding: 25px 20px;
    }

    .labnexa-cta h2 {
        font-size: 25px;
    }

}

</style>


<main>

    <!-- HERO SECTION -->

    <section class="labnexa-hero">

        <div class="container">

            <div class="row align-items-center">

                <div class="col-lg-6">

                    <div class="labnexa-hero-content">

                        <div class="labnexa-label">
                            <i class="bi bi-cpu"></i>
                            Laboratory Equipment Reservation System
                        </div>

                        <h1>
                            Your Research.<br>
                            Your Resources.<br>
                            <span>One Platform.</span>
                        </h1>

                        <p>
                            Welcome to LabNexa, a centralized platform designed
                            to simplify laboratory equipment reservations.
                            Discover available resources, request equipment
                            and manage your reservations efficiently.
                        </p>

                        <div class="hero-buttons">

                            <a href="login.php" class="labnexa-primary-btn">
                                Access LabNexa
                                <i class="bi bi-arrow-right"></i>
                            </a>

                            <a href="#labnexa-about" class="labnexa-secondary-btn">
                                Discover More
                                <i class="bi bi-arrow-down"></i>
                            </a>

                        </div>

                    </div>

                </div>

                <div class="col-lg-6">

                    <div class="labnexa-hero-image">

                        <img
                            src="https://images.unsplash.com/photo-1532094349884-543bc11b234d?auto=format&fit=crop&w=1100&q=90"
                            alt="Modern scientific research laboratory">

                        <div class="image-caption">

                            <i class="bi bi-microscope"></i>

                            <div>
                                <strong>Innovation Through Research</strong>
                                <small>Manage laboratory resources smarter</small>
                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>


    <!-- ABOUT SECTION -->

    <section class="labnexa-about section-padding" id="labnexa-about">

        <div class="container">

            <div class="row align-items-center">

                <div class="col-lg-6">

                    <div class="about-image">

                        <img
                            src="https://images.unsplash.com/photo-1579154204601-01588f351e67?auto=format&fit=crop&w=1000&q=85"
                            alt="Laboratory equipment and research">

                    </div>

                </div>

                <div class="col-lg-6">

                    <div class="about-content">

                        <div class="section-label">About LabNexa</div>

                        <h2>
                            Simplifying Laboratory Resource Management
                        </h2>

                        <p>
                            LabNexa is designed to make laboratory equipment
                            reservations easier and more organized. It provides
                            a centralized platform where students, researchers
                            and academic staff can explore equipment availability
                            and manage reservation requests.
                        </p>

                        <p>
                            By reducing manual coordination and improving access
                            to equipment information, LabNexa supports a more
                            efficient laboratory environment.
                        </p>

                        <div class="about-point">
                            <i class="bi bi-check-circle-fill"></i>
                            Easy access to equipment information
                        </div>

                        <div class="about-point">
                            <i class="bi bi-check-circle-fill"></i>
                            Organized reservation management
                        </div>

                        <div class="about-point">
                            <i class="bi bi-check-circle-fill"></i>
                            Better utilization of laboratory resources
                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>


    <!-- FEATURES SECTION -->

    <section class="labnexa-features section-padding" id="labnexa-features">

        <div class="container">

            <div class="text-center mb-5">

                <div class="section-label">What LabNexa Offers</div>

                <h2 class="section-title">
                    Designed for Efficient Reservations
                </h2>

                <p class="section-description">
                    Manage laboratory resources through a simple and
                    centralized reservation platform.
                </p>

            </div>

            <div class="row g-4">

                <div class="col-md-6 col-lg-4">
                    <div class="feature-card">
                        <div class="feature-icon">
                            <i class="bi bi-search"></i>
                        </div>
                        <h5>Equipment Discovery</h5>
                        <p>
                            Explore available laboratory equipment and
                            access important equipment details easily.
                        </p>
                    </div>
                </div>

                <div class="col-md-6 col-lg-4">
                    <div class="feature-card">
                        <div class="feature-icon">
                            <i class="bi bi-calendar-check"></i>
                        </div>
                        <h5>Easy Reservations</h5>
                        <p>
                            Submit equipment reservation requests and
                            manage your reservations conveniently.
                        </p>
                    </div>
                </div>

                <div class="col-md-6 col-lg-4">
                    <div class="feature-card">
                        <div class="feature-icon">
                            <i class="bi bi-clock-history"></i>
                        </div>
                        <h5>Availability Tracking</h5>
                        <p>
                            Check equipment availability and view the
                            current status of reservation requests.
                        </p>
                    </div>
                </div>

                <div class="col-md-6 col-lg-4">
                    <div class="feature-card">
                        <div class="feature-icon">
                            <i class="bi bi-shield-check"></i>
                        </div>
                        <h5>Secure Access</h5>
                        <p>
                            Access system functions through user accounts
                            and role-based permissions.
                        </p>
                    </div>
                </div>

                <div class="col-md-6 col-lg-4">
                    <div class="feature-card">
                        <div class="feature-icon">
                            <i class="bi bi-clipboard-data"></i>
                        </div>
                        <h5>Reservation History</h5>
                        <p>
                            Keep track of previous reservations and
                            equipment usage records.
                        </p>
                    </div>
                </div>

                <div class="col-md-6 col-lg-4">
                    <div class="feature-card">
                        <div class="feature-icon">
                            <i class="bi bi-graph-up-arrow"></i>
                        </div>
                        <h5>Resource Management</h5>
                        <p>
                            Support better laboratory resource planning
                            through organized equipment records.
                        </p>
                    </div>
                </div>

            </div>

        </div>

    </section>


    <!-- EQUIPMENT SECTION -->

    <section class="labnexa-equipment section-padding" id="labnexa-equipment">

        <div class="container">

            <div class="text-center mb-5">

                <div class="section-label">Laboratory Resources</div>

                <h2 class="section-title">
                    Explore Laboratory Equipment
                </h2>

                <p class="section-description">
                    A centralized platform to access and manage different
                    types of laboratory equipment.
                </p>

            </div>

            <div class="row g-4">

                <div class="col-md-6 col-lg-3">
                    <div class="equipment-card">

                        <img
                            src="https://images.unsplash.com/photo-1579154204601-01588f351e67?auto=format&fit=crop&w=700&q=85"
                            alt="Laboratory microscope">

                        <div class="equipment-card-content">
                            <h5>Microscopes</h5>
                            <p>
                                Laboratory microscopes used for
                                observation and scientific research.
                            </p>
                        </div>

                    </div>
                </div>

                <div class="col-md-6 col-lg-3">
                    <div class="equipment-card">

                        <img
                            src="https://images.unsplash.com/photo-1518770660439-4636190af475?auto=format&fit=crop&w=700&q=85"
                            alt="Electronic circuit equipment">

                        <div class="equipment-card-content">
                            <h5>Electronic Equipment</h5>
                            <p>
                                Electronic testing and measurement
                                equipment for technical experiments.
                            </p>
                        </div>

                    </div>
                </div>

                <div class="col-md-6 col-lg-3">
                    <div class="equipment-card">

                        <img
                            src="https://images.unsplash.com/photo-1581092160562-40aa08e78837?auto=format&fit=crop&w=700&q=85"
                            alt="Engineering laboratory equipment">

                        <div class="equipment-card-content">
                            <h5>Testing Devices</h5>
                            <p>
                                Devices used for practical testing,
                                measurements and experiments.
                            </p>
                        </div>

                    </div>
                </div>

                <div class="col-md-6 col-lg-3">
                    <div class="equipment-card">

                        <img
                            src="https://images.unsplash.com/photo-1581092921461-eab62e97a780?auto=format&fit=crop&w=700&q=85"
                            alt="3D printing and engineering equipment">

                        <div class="equipment-card-content">
                            <h5>3D Printers</h5>
                            <p>
                                Advanced equipment used for prototyping
                                and practical design activities.
                            </p>
                        </div>

                    </div>
                </div>

            </div>

        </div>

    </section>


    <!-- HOW IT WORKS SECTION -->

    <section class="labnexa-steps section-padding">

        <div class="container">

            <div class="text-center mb-5">

                <div class="section-label">Simple Process</div>

                <h2 class="section-title">
                    How LabNexa Works
                </h2>

                <p class="section-description">
                    Reserve laboratory equipment through a few simple steps.
                </p>

            </div>

            <div class="row g-4">

                <div class="col-md-4">
                    <div class="step-card">
                        <div class="step-number">01</div>
                        <h5>Access Your Account</h5>
                        <p>
                            Log in to LabNexa using your registered
                            account credentials.
                        </p>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="step-card">
                        <div class="step-number">02</div>
                        <h5>Select Equipment</h5>
                        <p>
                            Browse equipment details, check availability
                            and submit your reservation request.
                        </p>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="step-card">
                        <div class="step-number">03</div>
                        <h5>Manage Reservations</h5>
                        <p>
                            View your request status and manage your
                            approved equipment reservations.
                        </p>
                    </div>
                </div>

            </div>

        </div>

    </section>


    <!-- FEEDBACK SECTION -->

    <section class="labnexa-feedback section-padding" id="labnexa-feedback">

        <div class="container">

            <div class="text-center mb-5">

                <div class="section-label">User Experiences</div>

                <h2 class="section-title">
                    What Users Say
                </h2>

                <p class="section-description">
                    Feedback helps us improve the LabNexa experience.
                </p>

            </div>

            <!-- DISPLAY APPROVED FEEDBACK -->

            <div class="row g-4 mb-5">

                <?php if ($result && $result->num_rows > 0): ?>

                    <?php while ($row = $result->fetch_assoc()): ?>

                        <div class="col-md-6 col-lg-4">

                            <div class="feedback-card">

                                <div class="quote-icon">
                                    <i class="bi bi-quote"></i>
                                </div>

                                <p>
                                    <?= htmlspecialchars($row['feedback']) ?>
                                </p>

                                <h6>
                                    <?= htmlspecialchars($row['name']) ?>
                                </h6>

                            </div>

                        </div>

                    <?php endwhile; ?>

                <?php else: ?>

                    <div class="col-12 text-center">
                        <p class="text-muted">
                            No feedback available at the moment.
                        </p>
                    </div>

                <?php endif; ?>

            </div>

            <!-- FEEDBACK FORM -->

            <div class="row justify-content-center">

                <div class="col-lg-7">

                    <div class="feedback-form">

                        <h4 class="mb-2" style="color:#12345a; font-weight:750;">
                            Share Your Feedback
                        </h4>

                        <p class="text-muted mb-4" style="font-size:14px;">
                            We value your experience. Let us know what you think
                            about LabNexa.
                        </p>

                        <form id="feedbackForm">

                            <div class="mb-3">
                                <label for="feedbackName">Your Name</label>

                                <input
                                    type="text"
                                    class="form-control"
                                    id="feedbackName"
                                    name="name"
                                    placeholder="Enter your name"
                                    required>
                            </div>

                            <div class="mb-3">
                                <label for="feedbackMessage">Your Feedback</label>

                                <textarea
                                    class="form-control"
                                    id="feedbackMessage"
                                    name="feedback"
                                    rows="4"
                                    placeholder="Write your feedback here..."
                                    required></textarea>
                            </div>

                            <input
                                type="hidden"
                                name="date"
                                value="<?= date('Y-m-d') ?>">

                            <button type="submit" class="feedback-submit">
                                Submit Feedback
                                <i class="bi bi-send ms-2"></i>
                            </button>

                        </form>

                        <div id="feedbackResponse" class="mt-3"></div>

                    </div>

                </div>

            </div>

        </div>

    </section>


    <!-- CALL TO ACTION -->

    <section class="labnexa-cta">

        <div class="container">

            <h2>Ready to Simplify Your Laboratory Reservations?</h2>

            <p>
                Access LabNexa and manage your laboratory equipment
                reservations through one centralized platform.
            </p>

            <a href="login.php" class="labnexa-primary-btn">
                Get Started
                <i class="bi bi-arrow-right"></i>
            </a>

        </div>

    </section>

</main>


<!-- FOOTER -->

<footer class="labnexa-footer" id="footer">

    <div class="container">

        <div class="row g-4">

            <div class="col-lg-5">

                <div class="footer-brand">
                    <i class="bi bi-cpu me-2"></i>Lab<span>Nexa</span>
                </div>

                <p>
                    A centralized Laboratory Equipment Reservation System
                    designed to simplify equipment access, reservation
                    management and laboratory resource utilization.
                </p>

            </div>

            <div class="col-6 col-lg-3">

                <h6>Quick Links</h6>

                <a href="home.php">Home</a>
                <a href="#labnexa-about">About Us</a>
                <a href="#labnexa-features">Features</a>
                <a href="#labnexa-equipment">Equipment</a>

            </div>

            <div class="col-6 col-lg-4">

                <h6>Access LabNexa</h6>

                <a href="login.php">User Login</a>
                <a href="register_user.php">Register</a>
                <a href="#labnexa-feedback">Share Feedback</a>

                <p class="mt-3">
                    <i class="bi bi-building me-2"></i>
                    Laboratory Equipment Reservation System
                </p>

            </div>

        </div>

        <div class="footer-bottom">
            &copy; <?= date('Y') ?> LabNexa. All Rights Reserved.
        </div>

    </div>

</footer>


<!-- JAVASCRIPT FILES -->

<script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

<script>

$(document).ready(function () {

    $('#feedbackForm').on('submit', function (e) {

        e.preventDefault();

        let formData = $(this).serialize();

        $('#feedbackResponse').html(
            '<div class="alert alert-info">Submitting your feedback...</div>'
        );

        $.ajax({

            url: './feedbacks/add_feedbacks.php',

            type: 'POST',

            data: formData,

            success: function (response) {

                $('#feedbackResponse').html(response);

                $('#feedbackForm')[0].reset();

            },

            error: function () {

                $('#feedbackResponse').html(
                    '<div class="alert alert-danger">Unable to submit feedback. Please try again.</div>'
                );

            }

        });

    });

});

</script>

</body>
</html>

