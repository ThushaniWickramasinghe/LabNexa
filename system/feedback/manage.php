<?php
ob_start();
include_once '../init.php';

$link = "Feedback";
$breadcrumb_item = "Labs";
$breadcrumb_item_active = "Add";

//$searchTerm = isset($_GET['table_search']) ? $_GET['table_search'] : '';
?>
<div class="row">
    <div class="col-12">
          <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title">All Feedbacks</h3>

                <div class="card-tools">
                    <div class="input-group input-group-sm" style="width: 150px;">
                        <input type="text" name="table_search" class="form-control float-right" onkeyup="searchTable()" id="searchInput" placeholder="Search">

                        <div class="input-group-append">
                            <button type="submit" class="btn btn-default">
                                <i class="fas fa-search"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <!-- /.card-header -->
            <div class="card-body table-responsive p-0">

                <?php
                $db = dbConn();
                $sql = "SELECT * FROM feedbacks ";
                $result = $db->query($sql);
                ?>
                <table id="Table" class="table table-hover text-nowrap">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Date</th>
                            <th>Name</th>
                            <th>Feedback</th>

                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        if ($result->num_rows > 0) {
                            while ($row = $result->fetch_assoc()) {
                        ?>
                                <tr>
                                    <td><?= $row['feedback_id'] ?></td>
                                    <td><?= $row['date'] ?></td>
                                    <td><?= $row['name'] ?></td>
                                    <td><?= $row['feedback'] ?></td>

                                    <td><a id="approve-button" onclick="changeStatus(<?php echo $row['feedback_id'] ?>,<?php echo $row['is_approved'] ?>)" class="btn <?php echo $row['is_approved'] == 1 ? "btn-success" : "btn-warning" ?>"> <?php echo $row['is_approved'] == 1 ? "Approved" : "Pending" ?> </a></td>
                                      <td><a href="<?= SYS_URL ?>feedback/delete.php?feedback_id=<?= $row['feedback_id'] ?>" class="btn btn-danger"onclick="return confirmDelete()"> <i class="fas fa-trash"> Delete </a></td>
                                </tr>

                        <?php
                            }
                        }
                        ?>

                    </tbody>
                </table>
            </div>
            <!-- /.card-body -->
        </div>
        <!-- /.card -->
    </div>
</div>
<script>
    function changeStatus(id, status) {
        console.log(id)
        is_approved = status == 1 ? 0 : 1;
        $.ajax({
            url: './update_status.php',
            type: 'POST',
            data: {
                id: id,
                is_approved: is_approved
            },
            success: function(response) {
                console.log(response)
                location.reload();

            },
            error: function(error) {
                console.log(error)

            }

        });
    }
</script>
<?php
$content = ob_get_clean();
include '../layouts.php';
?>

<script>
    function confirmDelete() {
        return confirm("Are you sure you want to delete this record ?");
    }
    function searchTable() {
        var input, filter, table, tr, td, i, j, txtValue;
        input = document.getElementById("searchInput");
        filter = input.value.toLowerCase();
        table = document.getElementById("Table");
        tr = table.getElementsByTagName("tr");

        for (i = 1; i < tr.length; i++) {
            tr[i].style.display = "none";
            td = tr[i].getElementsByTagName("td");
            for (j = 0; j < td.length; j++) {
                if (td[j]) {
                    txtValue = td[j].textContent || td[j].innerText;
                    if (txtValue.toLowerCase().indexOf(filter) > -1) {
                        tr[i].style.display = "";
                        break;
                    }
                }
            }
        }
    }
</script>