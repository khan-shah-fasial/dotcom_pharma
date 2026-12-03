<?php

namespace App\Http\Controllers;

use App\Models\Cart;
use DB;
use Auth;
use App\Models\Order;
use App\Models\Upload;
use App\Models\Product;
use App\Models\OrderDetail;
use App\Utility\CartUtility;
use App\Utility\EmailUtility;
use App\Models\ProductBatch;
use Illuminate\Support\Facades\Log;
use Cookie;
use Illuminate\Http\Request;

class PurchaseHistoryController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
     */
    public function index()
    {
        $orders = Order::with(['orderDetails', 'shipment'])->where('user_id', Auth::user()->id)->orderBy('code', 'desc')->paginate(10);
        return view('frontend.user.purchase_history', compact('orders'));
    }

    protected function groupedOrderDetailsQuery(int $userId)
    {
        return OrderDetail::query()
            ->select(
                'order_details.product_id',
                'order_details.variation',
                DB::raw('COALESCE(products.name, "N/A") as product_name'),
                DB::raw('products.slug as product_slug'),
                DB::raw('products.thumbnail_img as product_thumbnail'),
                DB::raw('SUM(order_details.quantity) as total_qty'),
                DB::raw('SUM(order_details.price) as total_price'),
                DB::raw('SUM(order_details.tax) as total_tax'),
                DB::raw('SUM(order_details.shipping_cost) as total_shipping'),
                DB::raw('SUM(COALESCE(order_details.sale_price, order_details.price / NULLIF(order_details.quantity,0), 0) * order_details.quantity) as total_sale'),
                DB::raw('SUM(COALESCE(order_details.mrp_price, products.mrp_price, 0) * order_details.quantity) as total_mrp'),
                DB::raw('MAX(order_details.created_at) as last_purchase_at')
            )
            ->join('orders', 'orders.id', '=', 'order_details.order_id')
            ->leftJoin('products', 'products.id', '=', 'order_details.product_id')
            ->where('orders.user_id', $userId)
            ->groupBy(
                'order_details.product_id',
                'order_details.variation',
                'products.name',
                'products.slug',
                'products.thumbnail_img',
                'products.mrp_price'
            )
            ->orderByDesc(DB::raw('MAX(order_details.created_at)'));
    }

    public function pastOrders()
    {
        $userId = Auth::id();

        // Paginated, grouped order details (per product + variant)
        $groupedOrders = $this->groupedOrderDetailsQuery($userId)->paginate(10);

        // Eager-load product models for all products present in the grouped list
        // so the view can leverage the shared product card partial without N+1 queries.
        $productIds = $groupedOrders->pluck('product_id')->filter()->unique();

        $productsById = Product::whereIn('id', $productIds)
            ->with(['reviews']) // commonly used relations in product cards
            ->get()
            ->keyBy('id');

        return view('frontend.user.past_orders', [
            'groupedOrders' => $groupedOrders,
            'productsById'  => $productsById,
        ]);
    }

    public function spendAndSave()
    {
        $userId = Auth::id();

        $groupedOrders = $this->groupedOrderDetailsQuery($userId)
            ->paginate(10);

        $totals = OrderDetail::query()
            ->join('orders', 'orders.id', '=', 'order_details.order_id')
            ->leftJoin('products', 'products.id', '=', 'order_details.product_id')
            ->where('orders.user_id', $userId)
            ->selectRaw('SUM(COALESCE(order_details.sale_price, order_details.price / NULLIF(order_details.quantity,0), 0) * order_details.quantity) as total_sale')
            ->selectRaw('SUM(COALESCE(order_details.mrp_price, products.mrp_price, 0) * order_details.quantity) as total_mrp')
            ->first();

        $totalSale = (float) ($totals->total_sale ?? 0);
        $totalMrp = (float) ($totals->total_mrp ?? 0);
        $totalSaved = max($totalMrp - $totalSale, 0);
        $orderCount = Order::where('user_id', $userId)->count();
        $avgSavePerOrder = $orderCount > 0 ? $totalSaved / $orderCount : 0;

        return view('frontend.user.total_spend_save', compact('groupedOrders', 'totalSale', 'totalMrp', 'totalSaved', 'orderCount', 'avgSavePerOrder'));
    }

    public function digital_index()
    {
        $orders = DB::table('orders')
            ->orderBy('code', 'desc')
            ->join('order_details', 'orders.id', '=', 'order_details.order_id')
            ->join('products', 'order_details.product_id', '=', 'products.id')
            ->where('orders.user_id', Auth::user()->id)
            ->where('products.digital', '1')
            ->where('order_details.payment_status', 'paid')
            ->select('order_details.id')
            ->paginate(15);
        return view('frontend.user.digital_purchase_history', compact('orders'));
    }

    public function purchase_history_details($id)
    {
        $order = Order::where('id', decrypt($id))->where('user_id', Auth::id())->firstOrFail(); // own orders only
        if(env('DEMO_MODE') != 'On'){            
            $order->delivery_viewed = 1;
            $order->payment_status_viewed = 1;
            $order->save();
        }
        return view('frontend.user.order_details_customer', compact('order'));
    }

    public function download(Request $request)
    {
        $product = Product::findOrFail(decrypt($request->id));
        $downloadable = false;
        foreach (Auth::user()->orders as $key => $order) {
            foreach ($order->orderDetails as $key => $orderDetail) {
                if ($orderDetail->product_id == $product->id && $orderDetail->payment_status == 'paid') {
                    $downloadable = true;
                    break;
                }
            }
        }
        if ($downloadable) {
            $upload = Upload::findOrFail($product->file_name);
            if (env('FILESYSTEM_DRIVER') == "s3") {
                return \Storage::disk('s3')->download($upload->file_name, $upload->file_original_name . "." . $upload->extension);
            } else {
                if (file_exists(base_path('public/' . $upload->file_name))) {
                    return response()->download(base_path('public/' . $upload->file_name));
                }
            }
        } else {
            flash(translate('You cannot download this product.'))->success();
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function order_cancel($id)
    {
        $order = Order::where('id', $id)->where('user_id', auth()->user()->id)->first();
        if ($order && ($order->delivery_status == 'pending' && $order->payment_status == 'unpaid')) {
            $order->delivery_status = 'cancelled';
            $order->save();

            foreach ($order->orderDetails as $key => $orderDetail) {
                $statusBefore = (string) $orderDetail->delivery_status;
                $orderDetail->delivery_status = 'cancelled';
                $orderDetail->save();
                product_restock($orderDetail, $statusBefore);
            }

            \App\Models\CreditUse::releaseForOrder($order);

            // Order paid notification to Customer, Seller, & Admin
            EmailUtility::order_email($order, 'cancelled'); 

            flash(translate('Order has been canceled successfully'))->success();
        } else {
            flash(translate('Something went wrong'))->error();
        }

        return back();
    }

    public function re_order($id)
    {
        $user_id = Auth::user()->id;
        Log::info('Reorder initiated', ['user_id' => $user_id, 'order_id' => $id]);

        // if Cart has auction product check
        $carts = Cart::where('user_id', $user_id)->get();
        foreach ($carts as $cartItem) {
            $cart_product = Product::where('id', $cartItem['product_id'])->first();
            if ($cart_product->auction_product == 1) {
                flash(translate('Remove auction product from cart to add products.'))->error();
                return back();
            }
        }

        $order = Order::where('id', decrypt($id))->where('user_id', Auth::id())->firstOrFail(); // own orders only
        $success_msgs = [];
        $failed_msgs = [];
        $data['user_id'] = $user_id;
        foreach ($order->orderDetails as $key => $orderDetail) {
            $product = $orderDetail->product;

            if (
                !$product || $product->published == 0 ||
                $product->approved == 0 || ($product->wholesale_product && !addon_is_activated("wholesale"))
            ) {
                array_push($failed_msgs, translate('An item from this order is not available now.'));
                continue;
            }

            if ($product->auction_product == 0) {

                // If product min qty is greater then the ordered qty, then update the order qty 
                $order_qty = $orderDetail->quantity;
                if ($product->digital == 0 && $order_qty < $product->min_qty) {
                    $order_qty = $product->min_qty;
                }

                // Resolve stock by variant (same as product page) and ignore hidden stocks
                $product_stock = $product->stocks()
                    ->where('variant', $orderDetail->variation)
                    ->where('is_hidden', 0)
                    ->first();

                // Fallback: if no variant matched (non-variant product), pick first visible stock
                if (!$product_stock) {
                    $product_stock = $product->stocks()->where('is_hidden', 0)->first();
                }

                $cartIdentity = [
                    'user_id' => auth()->user()->id,
                    'product_id' => $product->id,
                ];
                if ($product_stock && $product_stock->id_variant) {
                    $cartIdentity['id_variant'] = $product_stock->id_variant;
                } else {
                    $cartIdentity['variation'] = $orderDetail->variation;
                }

                $cart = Cart::firstOrNew($cartIdentity);
                $cart->variation = $orderDetail->variation;
                $cart->id_variant = $product_stock->id_variant ?? null;

                if ($product_stock) {
                    Log::info('Reorder stock resolved', [
                        'product_id' => $product->id,
                        'variant' => $orderDetail->variation,
                        'stock_id' => $product_stock->id,
                    ]);

                    // Min qty requirement (stock min or product min, fallback 1)
                    $minQty = $product_stock->min_qty ?? $product->min_qty ?? 1;

                    // Pick first batch (asc) that meets minQty; if none, fail
                    $batch = ProductBatch::where('product_stock_id', $product_stock->id)
                        ->orderBy('id', 'asc')
                        ->get()
                        ->first(function ($b) use ($minQty) {
                            return ($b->qty ?? 0) >= $minQty;
                        });

                    // Determine available quantity (batch-aware, else stock) honoring minQty
                    $availableQty = 0;
                    if ($batch) {
                        $availableQty = $batch->qty ?? 0;
                        Log::info('Reorder batch selected', [
                            'product_id' => $product->id,
                            'batch_id' => $batch->id,
                            'batch_qty' => $availableQty,
                            'min_qty' => $minQty,
                        ]);
                    } else {
                        // If batches exist but none satisfy min qty, fail
                        $product_stock->loadMissing('batches');
                        if ($product_stock->batches && $product_stock->batches->count() > 0) {
                            $candidate = $product_stock->batches->first();
                            $availableQty = $candidate->qty ?? 0;
                            Log::warning('Reorder failed: no batch meets min qty', [
                                'product_id' => $product->id,
                                'variant' => $orderDetail->variation,
                                'stock_id' => $product_stock->id,
                                'min_qty' => $minQty,
                            ]);
                            array_push($failed_msgs, $product->getTranslation('name') . ' ' . translate('does not meet minimum batch quantity.'));
                            continue;
                        } else {
                            // No batches: use stock qty
                            $availableQty = $product_stock->qty ?? 0;
                        }
                    }

                    if ($product->digital != 1 && ($availableQty < $minQty || $availableQty <= 0)) {
                        array_push($failed_msgs, $product->getTranslation('name') . ' ' . translate(' is stock out or below minimum quantity.'));
                        Log::warning('Reorder failed: no available qty above min', [
                            'product_id' => $product->id,
                            'variant' => $orderDetail->variation,
                            'stock_id' => $product_stock->id,
                            'available' => $availableQty,
                            'min_qty' => $minQty,
                        ]);
                        continue;
                    }

                    // Desired quantity respects min_qty; if desired below min, bump to min, but never exceed available
                    $desiredQty = $order_qty;
                    if ($cart->exists) {
                        $desiredQty += $cart->quantity;
                    }
                    $desiredQty = max($desiredQty, $minQty);
                    $quantity = min($availableQty, $desiredQty);

                    // If after clamping the qty is still below min, fail
                    if ($quantity < $minQty) {
                        array_push($failed_msgs, $product->getTranslation('name') . ' ' . translate('does not meet minimum order quantity for available batch.'));
                        Log::warning('Reorder failed after clamp: qty below min', [
                            'product_id' => $product->id,
                            'variant' => $orderDetail->variation,
                            'stock_id' => $product_stock->id,
                            'available' => $availableQty,
                            'desired' => $desiredQty,
                            'min_qty' => $minQty,
                        ]);
                        continue;
                    }

                    // Price calculation matches product detail page (batch-first, role-aware, discount-aware)
                    if ($batch) {
                        $resolvedPrice = resolvePrice($product, $product_stock, $batch, $quantity);
                        $price = (float) ($resolvedPrice['price'] ?? 0);
                        $beforeProductAndBatchDiscount = (float) ($resolvedPrice['before_productandbatch_discount'] ?? $price);
                        $salePrice = (float) ($resolvedPrice['sale_price'] ?? $price);
                        $mrpPrice = $batch->mrp_price ?? $product_stock->mrp_price ?? $product->mrp_price;
                        $batchId = $batch->id;
                    } else {
                        $resolvedPrice = resolvePrice($product, $product_stock, null, $quantity);
                        $price = (float) ($resolvedPrice['price'] ?? 0);
                        $beforeProductAndBatchDiscount = (float) ($resolvedPrice['before_productandbatch_discount'] ?? $price);
                        $salePrice = (float) ($resolvedPrice['sale_price'] ?? $price);
                        $mrpPrice = $product_stock->mrp_price ?? $product->mrp_price;
                        $batchId = null;
                    }

                    $tax = CartUtility::tax_calculation($product, $salePrice);

                    CartUtility::save_cart_data($cart, $product, $price, $tax, $quantity, $mrpPrice, $salePrice, $batchId, false, $beforeProductAndBatchDiscount);
                    Log::info('Reorder item added', [
                        'product_id' => $product->id,
                        'variant' => $orderDetail->variation,
                        'stock_id' => $product_stock->id,
                        'batch_id' => $batchId,
                        'quantity' => $quantity,
                        'price' => $price,
                        'mrp' => $mrpPrice,
                    ]);
                    array_push($success_msgs, $product->getTranslation('name') . ' ' . translate('added to cart.'));
                } else {
                    array_push($failed_msgs, $product->getTranslation('name') . ' ' . translate('is stock out.'));
                    Log::warning('Reorder failed: stock not found', [
                        'product_id' => $product->id,
                        'variant' => $orderDetail->variation,
                    ]);
                }
            } else {
                array_push($failed_msgs, translate('You can not re order an auction product.'));
                break;
            }
        }

        foreach ($failed_msgs as $msg) {
            flash($msg)->warning();
        }
        foreach ($success_msgs as $msg) {
            flash($msg)->success();
        }

        return redirect()->route('cart');
    }
}
