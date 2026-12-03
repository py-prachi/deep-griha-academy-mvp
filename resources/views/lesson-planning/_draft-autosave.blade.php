{{-- Draft auto-save / restore for this form — see public/js/form-draft.js (loaded by the layout).
     Include with: @include('lesson-planning._draft-autosave', ['formId' => '...', 'draftKey' => '...']) --}}
<script>
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById(@json($formId));
    if (!form || !window.FormDraft) return;
    var key = @json($draftKey);

    // One-time carry-over of a draft saved by the previous version of this
    // feature (stored under the bare key, as a full copy of the form).
    try {
        var old = localStorage.getItem(key);
        if (old) {
            var o = JSON.parse(old);
            var newKey = 'dga_fd_' + ((window.DGA_DRAFT || {}).userId || 0) + '_' + key;
            if (o && o.data && !localStorage.getItem(newKey)) {
                localStorage.setItem(newKey, JSON.stringify({ t: o.t || Date.now(), changes: o.data }));
            }
            localStorage.removeItem(key);
        }
    } catch (e) {}

    FormDraft.attach(form, { key: key });
});
</script>
