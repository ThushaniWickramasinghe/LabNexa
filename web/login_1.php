<?php
session_start();
include 'header.php';
include '../function.php';
?>

<main id="main">
    <?php
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {

        extract($_POST);

        $username = dataClean($username);
        $password = dataClean($password);
        $message = array();

        if (empty($username)) {
            $message['username'] = "User Name should not be empty...!";
        }
        if (empty($password)) {
            $message['password'] = "Password should not be empty...!";
        }

        if (empty($message)) {
            $db = dbConn();
            $sql = "SELECT * FROM users u INNER JOIN students c ON c.UserId=u.UserId WHERE u.UserName='$username' and u.Status=1";
            $result = $db->query($sql);
            $sql1 = "SELECT * FROM users u INNER JOIN academicstaff c ON c.UserId=u.UserId WHERE u.UserName='$username' and u.Status=1";
            $result1 = $db->query($sql1);


            if ($result->num_rows == 1) {
                $row = $result->fetch_assoc();

                if (password_verify($password, $row['Password'])) {
                    $_SESSION['USERID'] = $row['UserId'];
                    $_SESSION['FIRSTNAME'] = $row['FirstName'];
                    $_SESSION['USERTYPE'] = $row['UserType'];
                    // header("Location:dashboard_student.php");
                    header("Location:student_dashboard.php");
                } else {
                    $message['password'] = "Invalid User Name or Password...!";
                }
            } else if ($result1->num_rows == 1) {
                $row1 = $result1->fetch_assoc();

                if (password_verify($password, $row1['Password'])) {
                    $_SESSION['USERID'] = $row1['UserId'];
                    $_SESSION['FIRSTNAME'] = $row1['FirstName'];
                    $_SESSION['USERTYPE'] = $row1['UserType'];
                    //header("Location:dashboard_teacher.php");
                    header("Location:teacher_dashboard.php");
                } else {
                    $message['password'] = "Invalid User Name or Password...!";
                }
            } else {
                $message['password'] = "Invalid User Name or Password...!";
            }
        }
    }
    ?>

    <section class="vh-100" style="background-image :url(assets/img/back.jpg)">
        <div class="container py-5 h-100">
            <div class="row d-flex justify-content-center align-items-center h-100">
                <div class="col col-xl-10">
                    <div class="card" style="border-radius: 1rem;">
                        <div class="row g-0">
                            <div class="col-sm-6 col-md-6 col-lg-5 d-none d-md-block  ">
                                <img src="assets/img/8888.jpg" alt="login form" class="img-fluid" style="border-radius: 1rem 0 0 1rem;" />
                            </div>

                            <div class="col-md-6 col-lg-7 d-flex align-items-center">
                                <div class="card-body p-4 p-lg-5 text-black">


                                    <form action="<?= htmlspecialchars($_SERVER['PHP_SELF']); ?>" method="post" role="form" novalidate>

                                        <h5 class="fw-normal mb-3 pb-3" style="letter-spacing: 1px;">Sign Into Your Account</h5>

                                        <div class="form-outline mb-4">
                                            <label for="name">User Name</label>
                                            <input type="text" class="form-control form-control-lg" name="username" id="username" placeholder="Enter your User Name" required>
                                            <span class="text-danger"><?= @$message['username'] ?></span>
                                        </div>

                                        <div class="form-outline mb-4">
                                            <label for="name">Password</label>
                                            <input type="password" class="form-control form-control-lg" name="password" id="password" placeholder="Enter your Password" required>
                                            <span class="text-danger"><?= @$message['password'] ?></span>
                                            <a href="reset_password/reset.php">Forgot Password?</a>
                                        </div>

                                        

                                        <div class="pt-1 mb-3">
                                            <button class="btn btn-primary btn-block" type="submit">Login</button>
                                        </div>

                                    </form>

                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

</main>

<?php
include 'footer.php';
?>