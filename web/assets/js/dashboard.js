
function confirmAction(message) {
    return confirm(message);
}

function filterTable(inputId, tableId) {
    const input = document.getElementById(inputId);
    const table = document.getElementById(tableId);

    if (!input || !table) {
        return;
    }

    input.addEventListener("keyup", function () {
        const value = this.value.toLowerCase();
        const rows = table.querySelectorAll("tbody tr");

        rows.forEach(row => {
            row.style.display = row.innerText.toLowerCase().includes(value)
                ? ""
                : "none";
        });
    });
}

document.addEventListener("DOMContentLoaded", function () {
    filterTable("equipmentSearch", "equipmentTable");
    filterTable("reservationSearch", "reservationTable");
});
