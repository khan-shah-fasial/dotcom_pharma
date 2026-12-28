<style>
.badge {
    height: auto;
    width: auto;
    font-size: 16px;
}
.card .sku-card-header {
    background: #616161;
    border-bottom: 1px solid #e0e6ed;
}
</style>
@if(count($combinations) > 0)
<div class="accordion" id="skuAccordion">
	@foreach ($combinations as $key => $combination)
		@php
			$sku = '';
			foreach (explode(' ', $product_name) as $value) {
				$sku .= substr($value, 0, 1);
			}

			$str = '';
			foreach ($combination as $index => $item){
				if($index > 0 ){
					$str .= '-'.str_replace(' ', '', $item);
					$sku .='-'.str_replace(' ', '', $item);
				}
				else{
					if($colors_active == 1){
						$color_name = \App\Models\Color::where('code', $item)->first()->name;
						$str .= $color_name;
						$sku .='-'.$color_name;
					}
					else{
						$str .= str_replace(' ', '', $item);
						$sku .='-'.str_replace(' ', '', $item);
					}
				}
			}
			$isOpen = 'show';
		@endphp
		@if(strlen($str) > 0)
		<div class="card mb-3 sku-card">
			<div class="card-header d-flex justify-content-between align-items-center sku-card-header" id="heading-{{ $key }}">
				<div class="d-flex align-items-center" style="gap:10px;">
					<span class="badge badge-primary">{{ $str }}</span>
				</div>
				<button class="btn btn-sm btn-outline-warning" type="button"
						data-toggle="collapse" data-target="#collapse-{{ $key }}"
						aria-expanded="true"
						aria-controls="collapse-{{ $key }}">
					{{ translate('Edit fields') }}
				</button>
			</div>
			<div id="collapse-{{ $key }}" class="collapse {{ $isOpen }}" aria-labelledby="heading-{{ $key }}">
				<div class="card-body">
					<div class="row gutters-10">
						<div class="col-md-4">
							<div class="border rounded p-2 h-100">
								<h6 class="text-muted mb-3">{{ translate('Identifiers') }}</h6>
								<div class="form-group mb-3">
									<label class="form-label mb-1">{{ translate('SKU') }}</label>
									<input
										type="text"
										name="sku_{{ $str }}"
										value="{{ request('sku_'.$str, '') }}"
										class="form-control variant-sku-input"
										required
									>
								</div>

								<div class="col-sm-12 mb-2">
									<div class="d-flex align-items-start">
										<label class="aiz-switch aiz-switch-success mb-0 mr-2 mt-1">
											<input
												type="checkbox"
												class="variant-hidden-toggle"
												name="is_hidden_{{ $str }}"
												value="1"
												{{ request('is_hidden_'.$str) ? 'checked' : '' }}
											>
											<span></span>
										</label>
										<div>
											<label class="form-label mb-0 d-block">{{ translate('Hide Variant from Product Details') }}</label>
											<small class="text-muted">{{ translate('Enable this to keep this variant unavailable on the product page.') }}</small>
										</div>
									</div>
								</div>

							</div>
						</div>

						<div class="col-md-8">
							<div class="border rounded p-2 h-100">
								<h6 class="text-muted mb-3">{{ translate('Inventory') }}</h6>

								<div class="form-row mb-3">
									<div class="col-sm-6 col-lg-4 mb-3 d-none">
										<label class="form-label mb-1">{{ translate('Selling Price') }}</label>
										<input
											type="number"
											lang="en"
											name="price_{{ $str }}"
											value="{{ request('price_'.$str, $unit_price) }}"
											min="0"
											step="0.01"
											class="form-control"
											readonly
										>
									</div>
									<div class="col-md-6 col-lg-4">
										<label class="form-label mb-1">{{ translate('Photo') }}</label>
										<div class=" input-group " data-toggle="aizuploader" data-type="image">
											<div class="input-group-prepend">
												<div class="input-group-text bg-soft-secondary font-weight-medium">{{ translate('Browse') }}</div>
											</div>
											<div class="form-control file-amount text-truncate">{{ translate('Choose File') }}</div>
											<input
												type="hidden"
												name="img_{{ $str }}"
												class="selected-files"
												value="{{ request('img_'.$str) }}"
											>
										</div>
										<div class="file-preview box sm"></div>
									</div>

								</div>
							</div>
						</div>
					</div>

					{{-- Weight, size, pack and minimum order quantity belong to the Weight And Dimension Master, so they are not asked for here. --}}
					<div class="alert alert-info py-2 mt-3 mb-0 dimension-master-note">
						{{ translate('Minimum order quantity, package count, weights and sizes are set in Weight And Dimension Master after the product is saved.') }}
					</div>

					{{-- Batches belong to Batch / Lot Master, so they are not asked for here. --}}
					<div class="alert alert-info py-2 mt-3 mb-0 batch-master-note">
						{{ translate('Batches are not added on this page. After the product is saved, add them in Batch / Lot Master.') }}
					</div>
					
				</div>
			</div>
		</div>
		@endif
	@endforeach
</div>
@endif

<script type="text/javascript">
	function toggleHiddenVariantFields(el) {
		var $card = $(el).closest('.sku-card');
		var isHidden = $(el).is(':checked');
		var $sku = $card.find('.variant-sku-input');

		$card.find('input, select, textarea').each(function () {
			var $field = $(this);
			if ($field.is('.variant-hidden-toggle') || $field.is('.variant-sku-input')) {
				return;
			}
			if (!$field.data('required-state-captured')) {
				$field.data('was-required', $field.prop('required'));
				$field.data('required-state-captured', true);
			}
			if (isHidden) {
				$field.prop('required', false).prop('disabled', true);
			} else {
				$field.prop('disabled', false).prop('required', !!$field.data('was-required'));
			}
		});

		if (isHidden) {
			$sku.val('-').prop('required', false);
		} else {
			$sku.prop('required', true);
		}
	}

	$(document).on('change', '.variant-hidden-toggle', function () {
		toggleHiddenVariantFields(this);
	});

	$(document).ready(function() {
		$('.variant-hidden-toggle').each(function () {
			toggleHiddenVariantFields(this);
		});
	});
</script>
