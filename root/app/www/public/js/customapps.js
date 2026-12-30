function loadCustomApps()
{
    $.post('ajax/customapps.php', { m: 'getCustomApps' }, function (resultData) {
        $('#custom-apps-list').html(resultData);
    }).fail(function (xhr) {
        loadingStop();
        $('#custom-apps-list').text('Failed to load custom apps (HTTP ' + xhr.status + ')').addClass('text-danger');
        toast('Custom App', 'Failed to load custom apps (HTTP ' + xhr.status + ')', 'error');
    });
}
// -------------------------------------------------------------------------------------------
function openCustomAppForm(id)
{
    loadingStart();

    $.post('ajax/customapps.php', { m: 'openCustomAppForm', id: id }, function (resultData) {
        dialogOpen({
            id: 'customAppForm',
            title: 'Edit Custom App',
            size: 'lg',
            body: resultData,
            footer: '<button class="btn btn-success" onclick="saveCustomApp(' + id + ')"><i class="far fa-save"></i> Save</button>',
            onOpen: function () {
                loadingStop();
            }
        });
    }).fail(function (xhr) {
        loadingStop();
        toast('Custom App', 'Failed to load the custom app form (HTTP ' + xhr.status + ')', 'error');
    });
}
// -------------------------------------------------------------------------------------------
function saveCustomApp(id)
{
    const iconFile = $('#custom-app-icon')[0].files[0];

    loadingStart();

    $.post('ajax/customapps.php', {
        m: 'saveCustomApp',
        id: id,
        name: $('#custom-app-name').val(),
        label: $('#custom-app-label').val(),
        api_version: $('#custom-app-api-version').val(),
        openapi_url: $('#custom-app-openapi-url').val()
    }, null, 'json').done(function (saved) {
        if (saved.error) {
            loadingStop();
            toast('Custom App', saved.error, 'error');
            return;
        }

        if (!iconFile) {
            reload();
            return;
        }

        const formData = new FormData();
        formData.append('m', 'uploadCustomAppIcon');
        formData.append('id', saved.id);
        formData.append('icon', iconFile);

        $.ajax({ type: 'POST', url: 'ajax/customapps.php', data: formData, processData: false, contentType: false, dataType: 'json' }).done(function (uploaded) {
            if (uploaded.error) {
                loadingStop();
                toast('Custom App', 'App saved but the icon was rejected: ' + uploaded.error, 'error');
                return;
            }

            reload();
        }).fail(function (xhr) {
            loadingStop();
            toast('Custom App', 'Icon upload failed (HTTP ' + xhr.status + ')', 'error');
        });
    }).fail(function (xhr) {
        loadingStop();
        toast('Custom App', 'Failed to save the custom app (HTTP ' + xhr.status + ')', 'error');
    });
}
// -------------------------------------------------------------------------------------------
function deleteCustomApp(id)
{
    if (!confirm('Are you sure you want to delete this custom app?')) {
        return;
    }

    $.post('ajax/customapps.php', { m: 'deleteCustomApp', id: id }, null, 'json').done(function (resultData) {
        if (resultData.error) {
            toast('Custom App', resultData.error, 'error');
            return;
        }

        reload();
    }).fail(function (xhr) {
        loadingStop();
        toast('Custom App', 'Failed to delete the custom app (HTTP ' + xhr.status + ')', 'error');
    });
}
// -------------------------------------------------------------------------------------------
let generatedPr = null;

function openGeneratePr(id)
{
    loadingStart();

    $.post('ajax/customapps.php', { m: 'openGeneratePr', id: id }, function (resultData) {
        dialogOpen({
            id: 'generatePr',
            title: 'Generate PR',
            size: 'lg',
            body: resultData,
            onOpen: function () {
                loadingStop();
                updateGeneratePr(id);
            }
        });
    }).fail(function (xhr) {
        loadingStop();
        toast('Custom App', 'Failed to load the dialog (HTTP ' + xhr.status + ')', 'error');
    });
}

function updateGeneratePr(id)
{
    const templates = $('#generatePr input:checked').map((index, elm) => elm.value).get();

    //-- NOTHING CAN BE COPIED OR TICKED WHILE THE TEXT AND FILE ARE OUT OF DATE
    $('#generatePr input, #generatePr .generate-pr-action').prop('disabled', true);

    $.post('ajax/customapps.php', { m: 'generatePr', id: id, templates: templates }, null, 'json').done(function (resultData) {
        if (resultData.error) {
            toast('Custom App', resultData.error, 'error');
            return;
        }

        generatedPr = resultData;
        $('#generate-pr-text').val(resultData.text);
        $('#generatePr .generate-pr-action').prop('disabled', false);
    }).fail(function (xhr) {
        toast('Custom App', 'Failed to generate the PR (HTTP ' + xhr.status + ')', 'error');
    }).always(function () {
        $('#generatePr input').prop('disabled', false);
    });
}

function downloadGeneratedPr()
{
    //-- GITHUB REJECTS .patch UPLOADS FROM LINUX
    const filename = generatedPr.filename + (navigator.userAgent.includes('Linux') ? '.txt' : '');
    const url      = URL.createObjectURL(new Blob([generatedPr.patch], { type: 'application/octet-stream' }));
    const link     = $('<a>').attr({ href: url, download: filename }).appendTo('body');

    link[0].click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

$(document).ready(function () {
    if ($('#custom-apps-list').length) {
        loadCustomApps();
    }
});
