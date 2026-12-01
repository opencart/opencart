import { registry, loader, config, storage, language, template, url, session, local, db, cart, tax, currency } from './index.js';

console.log(currency.format(1.00, 'USD'));

function decodeHTMLEntities(html) {
    var d = document.createElement('div');

    d.innerHTML = html;

    return d.textContent;
}

// Image Manager
$(document).on('click', '[data-oc-toggle=\'image\']', function(e) {
    var element = this;

    $('#modal-image').remove();

    $.ajax({
        url: 'index.php?route=common/filemanager&user_token=' + getURLVar('user_token') + '&target=' + encodeURIComponent($(element).attr('data-oc-target')) + '&thumb=' + encodeURIComponent($(element).attr('data-oc-thumb')),
        dataType: 'html',
        beforeSend: function() {
            $(element).button('loading');
        },
        complete: function() {
            $(element).button('reset');
        },
        success: function(html) {
            $('body').append(html);

            $('#modal-image').modal('show');
        }
    });
});
