function toggleFields() {
    var teacherFields = document.getElementById('teacherFields');
    var studentFields = document.getElementById('studentFields');

    if (document.getElementById('teacherRadio').checked) {
        teacherFields.classList.remove('hidden');
        studentFields.classList.add('hidden');
    } else if (document.getElementById('studentRadio').checked) {
        teacherFields.classList.add('hidden');
        studentFields.classList.remove('hidden');
    }
}
