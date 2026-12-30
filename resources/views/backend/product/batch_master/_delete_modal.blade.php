{{--
    "Delete this batch?" box for Batch / Lot Master. A .bm-delete button gives data-url and data-code.
    Buttons inside a live lot are answered by the form script; the others submit and go to the list.
--}}
<div class="modal fade" id="bm-delete-modal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <form class="modal-content" method="POST" action="">
            @csrf
            @method('DELETE')
            <div class="modal-header">
                <h5 class="modal-title h6">{{ translate('Delete batch') }} <span class="bm-delete-code"></span></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">{{ translate('The shop stops selling this batch and its stock is taken off.') }}</p>
                <p class="mb-0 text-muted">{{ translate('Old orders and invoices are unchanged.') }}</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-dismiss="modal">{{ translate('Cancel') }}</button>
                <button type="submit" class="btn btn-danger">{{ translate('Delete') }}</button>
            </div>
        </form>
    </div>
</div>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var $ = window.jQuery;
        var $modal = $('#bm-delete-modal').appendTo('body');
        $(document).on('click', '.bm-delete', function (e) {
            e.preventDefault();
            var $button = $(this);
            $modal.find('form').attr('action', $button.data('url')).data('block', $button.closest('.bm-live-lot'));
            $modal.find('.bm-delete-code').text($button.data('code'));
            $modal.find('[type=submit]').prop('disabled', false);
            $modal.modal('show');
        });
        $modal.find('form').on('submit', function (e) {
            var $form = $(this);
            var $block = $form.data('block');
            $form.find('[type=submit]').prop('disabled', true);
            if (!$block || !$block.length) {
                return;
            }
            // On the Add screen: delete in place, so rows typed but not saved are kept.
            e.preventDefault();
            $.post($form.attr('action'), $form.serialize()).done(function (answer) {
                $modal.modal('hide');
                $block.trigger('bm:deleted');
                AIZ.plugins.notify('success', answer.message);
            }).fail(function (xhr) {
                $form.find('[type=submit]').prop('disabled', false);
                AIZ.plugins.notify('danger', (xhr.responseJSON && xhr.responseJSON.message) || @json(translate('The batch could not be deleted. Please try again.')));
            });
        });
    });
</script>
