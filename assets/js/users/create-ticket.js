jQuery(document).ready(function() {

});

jQuery('.btn-submit').bind('click', function(e) {
    e.preventDefault();
    if (validate()) {
        processupdate();
    }
});

function validate() {
    var type = $("#type").val();
    var title = $("#title").val();
    var desc = $("#desc").val();

    if (type == '') {
        erroralert('Please select a type');
        return false;
    }

    if (title == '') {
        erroralert('Please enter a title.');
        return false;
    }

    if (desc == '') {
        erroralert('Please enter a message.');
        return false;
    }

    return true;
}

function processupdate() {
    var type = $("#type").val();
    var title = $("#title").val();
    var desc = $("#desc").val();
    var photo = $("#photo")[0].files[0];

    // multipart/form-data so the optional photo can ride along with the
    // rest of the fields in the same request — plain object/JSON data
    // (the old approach) can't carry a File at all.
    var formData = new FormData();
    formData.append('_token', token);
    formData.append('type', type);
    formData.append('title', title);
    formData.append('desc', desc);
    if (photo) {
        formData.append('photo', photo);
    }

    blockui();

    $.ajax({
        type: 'POST',
        url: BASEPATH + "/submit-create-ticket",
        data: formData,
        processData: false,
        contentType: false,
        dataType: 'json',
        success: function(result) {
            if (result.success) {
                successalert('Create ticket and send request successfully!');
                resetformdata();
            } else {
                erroralert(result.error);
            }
            unblockui();
        },
        error: function() {
            erroralert('An error occurred processing');
            unblockui();
        }
    });
}

function resetformdata(){
    $("#type").val('');
    $("#title").val('');
    $("#desc").val('');
    $("#photo").val('');
}
