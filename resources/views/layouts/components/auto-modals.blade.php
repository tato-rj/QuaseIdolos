<script type="text/javascript">
$(document).ready(function() {
    const picker = $('#guest-live-gigs-modal');
    const dialogs = $('.modal-autoshow');
    if (!picker.length) {
        dialogs.modal('show');
        return;
    }

    // Bootstrap supports one open modal at a time. Keep pending invitations and errors accessible.
    const queue = [picker[0], ...dialogs.not(picker).get()];
    function showNext() {
        const dialog = queue.shift();
        if (dialog)
            $(dialog).one('hidden.bs.modal', showNext).modal('show');
    }
    showNext();
});

@if(request()->isMethod('GET'))
// Browser history can restore the dismissed dialog or an obsolete membership.
window.addEventListener('pageshow', function(event) {
    if (event.persisted)
        window.location.reload();
});
@endif
</script>
