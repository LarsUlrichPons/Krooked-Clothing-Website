<?php
require __DIR__ . '/shared.php';
require_once __DIR__ . '/account_lib.php';

if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));   // sent with the order so it can't be forged

// Saved details for a signed-in customer: the default address fills the shipping form.
$cuser = current_user();
$saved = $cuser ? get_addresses($conn, (int)$cuser['id']) : [];
$def   = default_address($saved);
$pre = [
    'fullName' => $def['full_name'] ?? ($cuser['full_name'] ?? ''),
    'phone'    => $def['phone']     ?? ($cuser['phone'] ?? ''),
    'street'   => $def['street']    ?? '',
    'barangay' => $def['barangay']  ?? '',
    'city'     => $def['city']      ?? '',
    'postal'   => $def['postal']    ?? '',
];

page_start('Checkout', 'is-shop is-checkout');
?>
    <section class="checkout">
      <div class="checkout__container">
        <header class="checkout__head">
          <h1>Checkout</h1>
        </header>

        <div class="checkout__layout" id="checkoutLayout">
          <form class="checkout__stepper" id="checkoutForm" data-csrf="<?= e($_SESSION['csrf']) ?>" novalidate>
            <!-- STEP 1: Shipping Address -->
            <div class="cstep is-active" data-step="1">
              <div class="cstep__rail">
                <span class="cstep__num" aria-hidden="true">1</span>
                <span class="cstep__line"></span>
              </div>
              <div class="cstep__card">
                <button type="button" class="cstep__header" data-step-toggle="1" aria-expanded="true">
                  <span class="cstep__title">Shipping Address</span>
                  <span class="cstep__edit" hidden>Edit</span>
                </button>
                <div class="cstep__body">
                  <?php if ($def): ?>
                    <p class="cstep__hint">Filled in from your default address. <a href="account.php?tab=addresses">Manage addresses</a></p>
                  <?php elseif ($cuser): ?>
                    <p class="cstep__hint">Save an address in <a href="account.php?tab=addresses&amp;edit=0">your account</a> and it will be filled in here next time.</p>
                  <?php else: ?>
                    <p class="cstep__hint">Input your delivery details below. Sign in to use your saved address.</p>
                  <?php endif; ?>

                  <div class="cstep__grid">
                    <?php if (count($saved) > 1): ?>
                      <label class="cfield cfield--wide">
                        <span>Saved addresses</span>
                        <select id="savedAddress" name="savedAddress">
                          <?php foreach ($saved as $a): ?>
                            <option value="<?= (int)$a['id'] ?>"
                              data-full-name="<?= e($a['full_name']) ?>" data-phone="<?= e($a['phone']) ?>"
                              data-street="<?= e($a['street']) ?>" data-barangay="<?= e($a['barangay']) ?>"
                              data-city="<?= e($a['city']) ?>" data-postal="<?= e($a['postal']) ?>"
                              <?= (int)$a['is_default'] === 1 ? 'selected' : '' ?>>
                              <?= e(($a['label'] !== '' ? $a['label'] . ' — ' : '') . $a['full_name'] . ', ' . $a['street'] . ', ' . $a['city']) ?><?= (int)$a['is_default'] === 1 ? ' (default)' : '' ?>
                            </option>
                          <?php endforeach; ?>
                        </select>
                      </label>
                    <?php endif; ?>
                    <label class="cfield">
                      <span>Full Name*</span>
                      <input type="text" name="fullName" autocomplete="name" value="<?= e($pre['fullName']) ?>" required>
                      <small class="cfield__msg" role="alert"></small>
                    </label>
                    <label class="cfield">
                      <span>Mobile Number*</span>
                      <input type="tel" name="phone" autocomplete="tel" inputmode="numeric" pattern="[0-9]*" maxlength="11" placeholder="09XXXXXXXXX" value="<?= e($pre['phone']) ?>" required>
                      <small class="cfield__msg" role="alert"></small>
                    </label>
                    <label class="cfield">
                      <span>Street Address*</span>
                      <input type="text" name="street" autocomplete="street-address" value="<?= e($pre['street']) ?>" required>
                      <small class="cfield__msg" role="alert"></small>
                    </label>
                    <label class="cfield">
                      <span>Barangay*</span>
                      <input type="text" name="barangay" value="<?= e($pre['barangay']) ?>" required>
                      <small class="cfield__msg" role="alert"></small>
                    </label>
                    <label class="cfield">
                      <span>City*</span>
                      <input type="text" name="city" autocomplete="address-level2" value="<?= e($pre['city']) ?>" required>
                      <small class="cfield__msg" role="alert"></small>
                    </label>
                    <label class="cfield">
                      <span>Zip Code*</span>
                      <input type="text" name="postal" autocomplete="postal-code" inputmode="numeric" pattern="[0-9]*" maxlength="4" placeholder="1000" value="<?= e($pre['postal']) ?>" required>
                      <small class="cfield__msg" role="alert"></small>
                    </label>
                  </div>
                  <small class="cstep__status" id="step1Msg" role="alert"></small>
                  <div class="cstep__actions cstep__actions--end">
                    <button type="button" class="cbtn cbtn--primary" data-next="2">Proceed</button>
                  </div>
                </div>
              </div>
            </div>

            <!-- STEP 2: Shipping Method -->
            <div class="cstep" data-step="2">
              <div class="cstep__rail">
                <span class="cstep__num" aria-hidden="true">2</span>
                <span class="cstep__line"></span>
              </div>
              <div class="cstep__card">
                <button type="button" class="cstep__header" data-step-toggle="2" aria-expanded="false">
                  <span class="cstep__title">Shipping Method</span>
                  <span class="cstep__edit" hidden>Edit</span>
                </button>
                <div class="cstep__body" hidden>
                  <div class="cradio-group">
                    <label class="cradio-row">
                      <span class="cradio-left">
                        <input type="radio" name="shippingMethod" value="J&T Express" data-fee="45" checked>
                        <span class="cradio-dot"></span>
                        <span class="cradio-name">J&amp;T Express</span>
                      </span>
                      <span class="cradio-price">&#8369;45.00</span>
                    </label>
                    <label class="cradio-row">
                      <span class="cradio-left">
                        <input type="radio" name="shippingMethod" value="Ninja Van" data-fee="45">
                        <span class="cradio-dot"></span>
                        <span class="cradio-name">Ninja Van</span>
                      </span>
                      <span class="cradio-price">&#8369;45.00</span>
                    </label>
                    <label class="cradio-row">
                      <span class="cradio-left">
                        <input type="radio" name="shippingMethod" value="Flash Express" data-fee="38">
                        <span class="cradio-dot"></span>
                        <span class="cradio-name">Flash Express</span>
                      </span>
                      <span class="cradio-price">&#8369;38.00</span>
                    </label>
                  </div>
                  <div class="cstep__actions cstep__actions--split">
                    <button type="button" class="cbtn cbtn--ghost" data-prev="1">Back</button>
                    <button type="button" class="cbtn cbtn--primary" data-next="3">Proceed</button>
                  </div>
                </div>
              </div>
            </div>

            <!-- STEP 3: Payment -->
            <div class="cstep" data-step="3">
              <div class="cstep__rail">
                <span class="cstep__num" aria-hidden="true">3</span>
                <span class="cstep__line"></span>
              </div>
              <div class="cstep__card">
                <button type="button" class="cstep__header" data-step-toggle="3" aria-expanded="false">
                  <span class="cstep__title">Payment</span>
                  <span class="cstep__edit" hidden>Edit</span>
                </button>
                <div class="cstep__body" hidden>
                  <div class="cradio-group">
                    <label class="cradio-row">
                      <span class="cradio-left">
                        <input type="radio" name="payment" value="Cash on Delivery" checked>
                        <span class="cradio-dot"></span>
                        <span class="cradio-icon" aria-hidden="true">
                          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="6" width="20" height="12" rx="1"/><circle cx="12" cy="12" r="2.5"/></svg>
                        </span>
                        <span class="cradio-name">Cash on Delivery</span>
                      </span>
                    </label>
                    <label class="cradio-row">
                      <span class="cradio-left">
                        <input type="radio" name="payment" value="GCash">
                        <span class="cradio-dot"></span>
                        <span class="cradio-icon" aria-hidden="true">
                          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3a9 9 0 1 0 9 9h-9v-3h6"/><circle cx="12" cy="12" r="2"/></svg>
                        </span>
                        <span class="cradio-name">GCash</span>
                      </span>
                    </label>
                  </div>

                  <div class="cpayment-qr" id="gcashFields" hidden>
                    <div class="cpayment-qr__box">
                      <img src="images/gcash-qr.png" alt="GCash QR Code" id="gcashQrImg" onerror="this.style.display='none'; this.nextElementSibling.style.display='grid';">
                      <span class="cpayment-qr__fallback">QR Code</span>
                    </div>

                    <div class="cstep__grid cstep__grid--gray">
                      <label class="cfield">
                        <span>Reference Name*</span>
                        <input type="text" name="gcashName" autocomplete="name">
                        <small class="cfield__msg" role="alert"></small>
                      </label>
                      <label class="cfield">
                        <span>Reference Number*</span>
                        <input type="text" name="gcashNumber" inputmode="numeric" pattern="[0-9]*" maxlength="16" placeholder="13-digit GCash ref no.">
                        <small class="cfield__msg" role="alert"></small>
                      </label>
                    </div>

                    <div class="cupload">
                      <label class="cupload__dropzone" for="gcashReceipt">
                        <span class="cupload__label">Upload Payment Screenshot / Receipt*</span>
                        <span class="cupload__btn">Choose File</span>
                        <span class="cupload__meta">JPG, PNG, or WEBP · Max 5MB</span>
                        <input type="file" id="gcashReceipt" name="gcashReceipt" accept="image/jpeg,image/png,image/webp" hidden>
                      </label>
                      <small class="cfield__msg" id="gcashReceiptMsg" role="alert"></small>
                      <div class="cupload__preview" id="gcashPreview" hidden>
                        <img src="" alt="Uploaded payment receipt preview" id="gcashPreviewImg">
                        <div class="cupload__file-info">
                          <strong id="gcashFileName"></strong>
                          <button type="button" class="cupload__remove" id="gcashRemoveFile">Remove</button>
                        </div>
                      </div>
                    </div>
                  </div>

                  <div class="cstep__actions cstep__actions--split">
                    <button type="button" class="cbtn cbtn--ghost" data-prev="2">Back</button>
                    <button type="button" class="cbtn cbtn--primary" data-next="4">Proceed</button>
                  </div>
                </div>
              </div>
            </div>

            <!-- STEP 4: Review -->
            <div class="cstep" data-step="4">
              <div class="cstep__rail">
                <span class="cstep__num" aria-hidden="true">4</span>
              </div>
              <div class="cstep__card">
                <button type="button" class="cstep__header" data-step-toggle="4" aria-expanded="false">
                  <span class="cstep__title">Review</span>
                </button>
                <div class="cstep__body" hidden>
                  <div class="creview">
                    <p class="creview__heading">Details Summary</p>
                    <div class="creview__block">
                      <span class="creview__label">Shipping address</span>
                      <p class="creview__value" id="reviewAddress">—</p>
                    </div>
                    <div class="creview__block">
                      <span class="creview__label">Shipping Method</span>
                      <p class="creview__value" id="reviewShipping">—</p>
                    </div>
                    <div class="creview__block">
                      <span class="creview__label">Payment</span>
                      <p class="creview__value" id="reviewPayment">—</p>
                    </div>
                    <div class="creview__block" id="reviewReceiptBlock" hidden>
                      <span class="creview__label">Payment Receipt</span>
                      <p class="creview__value" id="reviewReceipt">—</p>
                    </div>
                  </div>

                  <p class="checkout__error" id="checkoutError" role="alert" hidden></p>

                  <div class="cstep__actions cstep__actions--center">
                    <button type="button" class="cbtn cbtn--ghost" data-prev="3">Back</button>
                    <button type="submit" class="cbtn cbtn--primary">Confirm</button>
                  </div>
                </div>
              </div>
            </div>
          </form>

          <!-- RIGHT COLUMN: Summary & Cart -->
          <aside class="checkout__summary" aria-labelledby="summaryTitle">
            <h2 id="summaryTitle">Summary</h2>

            <div class="checkout__empty" id="checkoutEmpty" hidden>
              <p>Your cart is empty.</p>
              <a href="<?= e($shopUrl) ?>">Continue shopping</a>
            </div>

            <div class="checkout__totals" id="checkoutTotals" hidden>
              <div class="checkout__total-row">
                <span>Sub Total:</span>
                <strong id="checkoutSubtotal">&#8369;0.00</strong>
              </div>
              <div class="checkout__total-row">
                <span>Shipping:</span>
                <strong id="checkoutShipping">&#8369;45.00</strong>
              </div>
              <div class="checkout__grand-total">
                <span>Total</span>
                <strong id="checkoutTotal">&#8369;0.00</strong>
              </div>
            </div>

            <div class="checkout__cart-block" id="checkoutCartBlock" hidden>
              <div class="checkout__cart-head">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                  <path d="M3 4h2l2.4 11.2a1 1 0 0 0 1 .8h9.8a1 1 0 0 0 1-.8L21 7H6"/>
                  <circle cx="9" cy="20" r="1.4"/>
                  <circle cx="18" cy="20" r="1.4"/>
                </svg>
                <span>Cart (<span id="checkoutItemCount">0</span> items)</span>
              </div>
              <ul class="checkout__items" id="checkoutItems"></ul>
            </div>
          </aside>
        </div>

        <section class="checkout__success" id="checkoutSuccess" aria-live="polite" hidden>
          <span class="checkout__success-mark">&#10003;</span>
          <p class="checkout__eyebrow">Order confirmed</p>
          <h2>Thank you for your order.</h2>
          <p>Your order has been placed and your cart has been cleared.</p>
          <a class="cbtn cbtn--primary" href="<?= e($shopUrl) ?>">Continue shopping</a>
        </section>
      </div>
    </section>

    <!-- Order Confirmed Pop-Up Modal -->
        <div class="cmodal-backdrop" id="checkoutModalBackdrop" hidden></div>
        <div class="cmodal" id="checkoutModal" role="dialog" aria-modal="true" aria-labelledby="checkoutModalTitle" hidden>
          <div class="cmodal__card">
            <button type="button" class="cmodal__close" id="checkoutModalClose" aria-label="Close confirmation">&times;</button>
            <span class="checkout__success-mark">&#10003;</span>
            <p class="checkout__eyebrow">Order confirmed</p>
            <h2 id="checkoutModalTitle">Thank you for your order.</h2>
            <p class="cmodal__desc">Your order has been placed and your cart has been cleared.</p>
            <div class="cmodal__meta" id="checkoutModalMeta"></div>
            <div class="cmodal__actions">
              <a class="cbtn cbtn--ghost" href="account.php?tab=purchase">View my orders</a>
              <a class="cbtn cbtn--primary" href="<?= e($shopUrl) ?>">Continue shopping</a>
            </div>
          </div>
        </div>
<?php page_end(); ?>