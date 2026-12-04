<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Route;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class RouteServiceProvider extends ServiceProvider
{
  /**
   * This namespace is applied to your controller routes.
   *
   * In addition, it is set as the URL generator's root namespace.
   *
   * @var string
   */
   protected $namespace = null;

  /**
   * Define your route model bindings, pattern filters, etc.
   *
   * @return void
   */
  public function boot()
  {
    //

    parent::boot();

    $this->configureRateLimiting();
  }

  /**
   * Define the routes for the application.
   *
   * @return void
   */
    public function map()
    {
      // Mobile app API: only when MOBILE_API_ENABLED=true (config/app.php mobile_api).
      if (config('app.mobile_api')) {
        $this->mapApiRoutes();

        $this->mapApiSellerRoutes();
      }

      $this->mapAdminRoutes();

      $this->mapSellerRoutes();

      $this->mapAffiliateRoutes();

      $this->mapRefundRoutes();

      $this->mapClubPointsRoutes();

      $this->mapOtpRoutes();

      $this->mapOfflinePaymentRoutes();

      $this->mapAfricanPaymentGatewayRoutes();

      $this->mapPaytmRoutes();

      $this->mapPosRoutes();

      $this->mapSellerPackageRoutes();

      $this->mapDeliveryBoyRoutes();

      $this->mapAuctionRoutes();

      $this->mapWholesaleRoutes();

      $this->mapWebRoutes();

    // $this->mapInstallRoutes();

    //$this->mapUpdateRoutes();

    }
  /**
   * Define the "b2b" routes for the application.
   *
   * These routes all receive session state, CSRF protection, etc.
   *
   * @return void
   */
  protected function mapWholesaleRoutes()
  {
    Route::middleware('web')
       ->namespace($this->namespace)
       ->group(base_path('routes/wholesale.php'));
  }

  /**
   * Define the "delivery boy" routes for the application.
   *
   * These routes all receive session state, CSRF protection, etc.
   *
   * @return void
   */
  protected function mapDeliveryBoyRoutes()
  {
    Route::middleware('web')
       ->namespace($this->namespace)
       ->group(base_path('routes/delivery_boy.php'));
  }

    /**
   * Define the "auction" routes for the application.
   *
   * These routes all receive session state, CSRF protection, etc.
   *
   * @return void
   */
  protected function mapAuctionRoutes()
  {
    Route::middleware('web')
       ->namespace($this->namespace)
       ->group(base_path('routes/auction.php'));
  }

  /**
   * Define the "seller package" routes for the application.
   *
   * These routes all receive session state, CSRF protection, etc.
   *
   * @return void
   */
  protected function mapSellerPackageRoutes()
  {
    Route::middleware('web')
       ->namespace($this->namespace)
       ->group(base_path('routes/seller_package.php'));
  }

  /**
   * Define the "affiliate" routes for the application.
   *
   * These routes all receive session state, CSRF protection, etc.
   *
   * @return void
   */
  protected function mapAffiliateRoutes()
  {
    Route::middleware('web')
       ->namespace($this->namespace)
       ->group(base_path('routes/affiliate.php'));
  }

  /**
   * Define the "offline payment" routes for the application.
   *
   * These routes all receive session state, CSRF protection, etc.
   *
   * @return void
   */
  protected function mapOfflinePaymentRoutes()
  {
    Route::middleware('web')
       ->namespace($this->namespace)
       ->group(base_path('routes/offline_payment.php'));
  }


  /**
   * Define the "Asian payment" routes for the application.
   *
   * These routes all receive session state, CSRF protection, etc.
   *
   * @return void
   */
  protected function mapPaytmRoutes()
  {
    Route::middleware('web')
       ->namespace($this->namespace)
       ->group(base_path('routes/paytm.php'));
  }

  /**
   * Define the "African payment" routes for the application.
   *
   * These routes all receive session state, CSRF protection, etc.
   *
   * @return void
   */
  protected function mapAfricanPaymentGatewayRoutes()
  {
    Route::middleware('web')
       ->namespace($this->namespace)
       ->group(base_path('routes/african_pg.php'));
  }

  /**
   * Define the "refund" routes for the application.
   *
   * These routes all receive session state, CSRF protection, etc.
   *
   * @return void
   */
  protected function mapRefundRoutes()
  {
    Route::middleware('web')
       ->namespace($this->namespace)
       ->group(base_path('routes/refund_request.php'));
  }

  /**
   * Define the "club points" routes for the application.
   *
   * These routes all receive session state, CSRF protection, etc.
   *
   * @return void
   */
  protected function mapClubPointsRoutes()
  {
    Route::middleware('web')
       ->namespace($this->namespace)
       ->group(base_path('routes/club_points.php'));
  }

  /**
   * Define the "OTP System" routes for the application.
   *
   * These routes all receive session state, CSRF protection, etc.
   *
   * @return void
   */
  protected function mapOtpRoutes()
  {
    Route::middleware('web')
       ->namespace($this->namespace)
       ->group(base_path('routes/otp.php'));
  }

  /**
   * Define the "POS System" routes for the application.
   *
   * These routes all receive session state, CSRF protection, etc.
   *
   * @return void
   */
  protected function mapPosRoutes()
  {
    Route::middleware('web')
       ->namespace($this->namespace)
       ->group(base_path('routes/pos.php'));
  }

  /**
   * Define the "updating" routes for the application.
   *
   * These routes all receive session state, CSRF protection, etc.
   *
   * @return void
   */
  protected function mapUpdateRoutes()
  {
    Route::middleware('web')
       ->namespace($this->namespace)
       ->group(base_path('routes/update.php'));
  }

  /**
   * Define the "installation" routes for the application.
   *
   * These routes all receive session state, CSRF protection, etc.
   *
   * @return void
   */
  protected function mapInstallRoutes()
  {
    Route::middleware('web')
       ->namespace($this->namespace)
       ->group(base_path('routes/install.php'));
  }

  /**
   * Define the "web" routes for the application.
   *
   * These routes all receive session state, CSRF protection, etc.
   *
   * @return void
   */
  protected function mapWebRoutes()
  {
    Route::middleware('web')
       ->namespace($this->namespace)
       ->group(base_path('routes/web.php'));
  }

  /**
   * Define the "admin" routes for the application.
   *
   * These routes all receive session state, CSRF protection, etc.
   *
   * @return void
   */
  protected function mapAdminRoutes()
  {
    Route::middleware('web')
       ->namespace($this->namespace)
       ->group(base_path('routes/admin.php'));
  }

  /**
   * Define the "seller" routes for the application.
   *
   * These routes all receive session state, CSRF protection, etc.
   *
   * @return void
   */
  protected function mapSellerRoutes()
  {
    Route::middleware('web')
       ->namespace($this->namespace)
       ->group(base_path('routes/seller.php'));
  }

  /**
   * Define the "api" routes for the application.
   *
   * These routes are typically stateless.
   *
   * @return void
   */
  protected function mapApiSellerRoutes()
  {
    Route::prefix('api')
       ->middleware('api')
       ->namespace($this->namespace)
       ->group(base_path('routes/api_seller.php'));
  }

  /**
   * Define the "api" routes for the application.
   *
   * These routes are typically stateless.
   *
   * @return void
   */
  protected function mapApiRoutes()
  {
    Route::prefix('api')
       ->middleware('api')
       ->namespace($this->namespace)
       ->group(base_path('routes/api.php'));
  }

  /**
     * Configure the rate limiters for the application.
     *
     * @return void
     */
    protected function configureRateLimiting()
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(600)->by(optional($request->user())->id ?: $request->ip());
        });

        // Sending an OTP costs an SMS: per IP, a few a minute and a cap per hour.
        RateLimiter::for('otp-send', function (Request $request) {
            return self::otpSendLimits($request);
        });

        // Checking an OTP / reset code: stop guessing 4–6 digit codes.
        RateLimiter::for('otp-verify', function (Request $request) {
            return [
                Limit::perMinute(10)->by('otp-verify-m:' . $request->ip()),
                Limit::perHour(60)->by('otp-verify-h:' . $request->ip()),
            ];
        });

        // GSTIN / IFSC / KYC lookups call paid APIs (Surepass) per request.
        RateLimiter::for('paid-lookup', function (Request $request) {
            return [
                Limit::perMinute(20)->by('lookup-m:' . $request->ip()),
                Limit::perDay(300)->by('lookup-d:' . $request->ip()),
            ];
        });

        // Registration wizard: each step is a request, some steps call Surepass.
        RateLimiter::for('registration', function (Request $request) {
            $limits = [
                Limit::perMinute(60)->by('reg-m:' . $request->ip()),
                Limit::perDay(600)->by('reg-d:' . $request->ip()),
            ];
            // The wizard's OTP steps send or check codes: same budget as the OTP routes.
            $step = (string) optional($request->route())->parameter('param');
            if (in_array($step, ['verify-phone', 'verify-email'], true)) {
                $limits = array_merge($limits, self::otpSendLimits($request));
            } elseif (in_array($step, ['verify-phone-otp', 'verify-email-otp'], true)) {
                $limits[] = Limit::perMinute(10)->by('otp-verify-m:' . $request->ip());
                $limits[] = Limit::perHour(60)->by('otp-verify-h:' . $request->ip());
            }
            return $limits;
        });
    }

    /**
     * Sending an OTP costs an SMS / email: per IP, and per destination number or
     * address, so one phone can't be flooded from many IPs.
     */
    private static function otpSendLimits(Request $request): array
    {
        $limits = [
            Limit::perMinute(5)->by('otp-send-m:' . $request->ip()),
            Limit::perHour(20)->by('otp-send-h:' . $request->ip()),
        ];
        $to = preg_replace('/\D/', '', (string) $request->input('phone')) ?: strtolower(trim((string) $request->input('email')));
        if ($to === '' && $request->route('phone')) {
            $to = preg_replace('/\D/', '', (string) $request->route('phone'));
        }
        if ($to !== '') {
            $limits[] = Limit::perHour(5)->by('otp-send-to:' . sha1($to));
        }
        return $limits;
    }

}
