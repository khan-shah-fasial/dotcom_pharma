{{--
    Preview for PDFs chosen on the product form. Include once, in the "modal" section.
    Every PDF the file chooser lists gets a Preview button that opens it here, saved or just picked.
--}}
<div class="modal fade" id="pdf-preview-modal" tabindex="-1" role="dialog" aria-labelledby="pdf-preview-title" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title h6 text-truncate" id="pdf-preview-title"></h5>
                <a href="#" class="btn btn-sm btn-soft-primary ml-auto mr-2 text-nowrap d-none" id="pdf-preview-open" target="_blank" rel="noopener">{{ translate('Open in new tab') }}</a>
                <button type="button" class="close ml-0" data-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
            </div>
            <div class="modal-body p-0" style="height: 78vh;">
                <div id="pdf-preview-note" class="h-100 d-flex align-items-center justify-content-center text-center text-muted p-4"></div>
                <iframe id="pdf-preview-frame" class="w-100 h-100 border-0 d-none" title="{{ translate('PDF Preview') }}"></iframe>
            </div>
        </div>
    </div>
</div>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (!window.jQuery) {
            return;
        }
        var $ = window.jQuery;
        var $modal = $('#pdf-preview-modal').appendTo('body');
        var $frame = $('#pdf-preview-frame');
        var $note = $('#pdf-preview-note');
        var $open = $('#pdf-preview-open');
        var opened = 0;

        // The file chooser redraws its list by itself, so add the button whenever a PDF appears in one.
        function addButtons() {
            $('.file-preview-item').not('[data-pdf-ready]').each(function () {
                var $item = $(this).attr('data-pdf-ready', '1');
                if ($.trim($item.find('.ext').text()).toLowerCase() !== '.pdf') {
                    return;
                }
                $item.find('.thumb').addClass('js-pdf-preview c-pointer');
                $('<button type="button" class="btn btn-sm btn-soft-primary text-nowrap w-100 px-1 py-1 js-pdf-preview"></button>')
                    .append('<i class="las la-eye"></i> ')
                    .append(document.createTextNode(@json(translate('Preview'))))
                    .insertBefore($item.find('.remove'));
            });
        }
        new MutationObserver(addButtons).observe(document.body, { childList: true, subtree: true });
        addButtons();

        function note(text) {
            $frame.addClass('d-none').removeAttr('src');
            $open.addClass('d-none');
            $note.text(text).removeClass('d-none').addClass('d-flex');
        }

        function show(url) {
            $note.removeClass('d-flex').addClass('d-none');
            $open.attr('href', url).removeClass('d-none');
            $frame.attr('src', url).removeClass('d-none');
        }

        $(document).on('click', '.js-pdf-preview', function () {
            var $item = $(this).closest('.file-preview-item');
            var missing = @json(translate('This PDF could not be found. Please choose or upload it again.'));
            var turn = ++opened;
            $('#pdf-preview-title').text($item.attr('title') || '');
            note(@json(translate('Loading')));
            $modal.modal('show');

            $.post(AIZ.data.appUrl + '/aiz-uploader/get_file_by_ids', { _token: AIZ.data.csrf, ids: String($item.data('id')) })
                .done(function (files) {
                    var url = files && files[0] ? files[0].file_name : '';
                    if (turn !== opened) {
                        return;
                    }
                    if (!url) {
                        note(missing);
                        return;
                    }
                    // Ask first, so a missing file gives a clear message and not an error page in the box.
                    fetch(url, { method: 'HEAD' }).then(function (answer) {
                        return answer.ok;
                    }, function () {
                        return true; // a file kept on another site cannot be asked; just open it
                    }).then(function (found) {
                        if (turn === opened) {
                            found ? show(url) : note(missing);
                        }
                    });
                })
                .fail(function () {
                    if (turn === opened) {
                        note(@json(translate('The PDF could not be opened. Please try again.')));
                    }
                });
        });

        $modal.on('hidden.bs.modal', function () {
            opened++;
            note('');
        });
    });
</script>
