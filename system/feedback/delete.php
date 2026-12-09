<?php
include_once '../init.php';
if ($_SERVER['REQUEST_METHOD'] == 'GET') {
    extract($_GET);
    $db = dbConn();
    $sql = "DELETE feedbacks FROM feedbacks WHERE feedback_id= '$feedback_id'";
    $db->query($sql); 
    header("Location:manage.php");
}

