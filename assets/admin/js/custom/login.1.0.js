// JavaScript Document
$('document').ready(function() {
    bindEvents();
});

// One login request at a time. Enter on the focused button (keypress + click)
// or a double click used to send two requests: the 2nd one carried the old
// session cookie (Laravel renews the session id on login), got 419 and its
// fresh, logged-out session cookie replaced the good one, so the next admin
// page went back to the login screen.
var loginBusy = false;

function bindEvents() {
    $("#btnLogin").on("click", function(e) {
        e.preventDefault();
        login();
    });

    $("#username, #password").on("keydown", function(e) {
        if (e.key === "Enter" || e.keyCode == 13) {
            e.preventDefault();
            login();
        }
    });
}

function setBusy(busy) {
    loginBusy = busy;
    $("#btnLogin").prop("disabled", busy);
}

function login() {
    if (loginBusy) {
        return;
    }
    setBusy(true);

    var username = $("#username").val();
    var password = $("#password").val();

    var reqObj = {
        _token: $("#token").val(),
        username: username,
        password: password
    };

    $.ajax({
        type: 'POST',
        url: BASEPATH + "/admin/process-admin-login",
        data: reqObj,
        dataType: 'json',
        success: function(result) {
            if (result.success) {
                // stay busy: the page is leaving
                window.location.href = BASEPATH + "/admin/home";
            } else {
                setBusy(false);
                showError(Errors[result.error_code]);
            }
        },
        error: function(xhr) {
            if (xhr.status == 419) {
                // page was open too long (session/CSRF expired): reload for a fresh token
                window.location.reload();
                return;
            }
            setBusy(false);
            showError("An error occurred. Please try later.");
        }
    });
}
