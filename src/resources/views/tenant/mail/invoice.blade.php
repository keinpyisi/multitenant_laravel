<!doctype html>
<html lang="ja">

<head>
  <meta charset="utf-8">
  <meta content="ie=edge" http-equiv="x-ua-compatible">
  <meta content="width=device-width, initial-scale=1" name="viewport">

  {{-- Use a plain, escaped title. Titles don’t support HTML like <br> in many clients --}}
  <title>{{ $subject }}</title>

  <style type="text/css">
    /* ====== Base Resets ====== */
    html,
    body {
      margin: 0;
      padding: 0;
      height: 100%;
    }

    body {
      -webkit-font-smoothing: antialiased;
      -ms-text-size-adjust: 100%;
      -webkit-text-size-adjust: 100%;
      background-color: #f4f5f6;
      color: #111827;
      font-family: Helvetica, Arial, system-ui, -apple-system, Segoe UI, Roboto, "Hiragino Kaku Gothic ProN", "Yu Gothic", Meiryo, sans-serif;
      font-size: 16px;
      line-height: 1.5;
    }

    table {
      border-collapse: separate;
      mso-table-lspace: 0pt;
      mso-table-rspace: 0pt;
      width: 100%;
    }

    img {
      border: 0;
      outline: none;
      text-decoration: none;
      -ms-interpolation-mode: bicubic;
    }

    .container {
      max-width: 600px;
      margin: 0 auto !important;
      width: 600px;
    }

    .content {
      box-sizing: border-box;
      margin: 0 auto;
      max-width: 600px;
    }

    .main {
      background: #ffffff;
      border: 1px solid #eaebed;
      border-radius: 16px;
      width: 100%;
    }

    .wrapper {
      box-sizing: border-box;
      padding: 24px;
    }

    .spacer24 {
      font-size: 0;
      line-height: 0;
      height: 24px;
    }

    .muted {
      color: #6b7280 !important;
    }

    .text-xs {
      font-size: 12px !important;
    }

    .text-sm {
      font-size: 14px !important;
    }

    .text-right {
      text-align: right !important;
    }

    .text-center {
      text-align: center !important;
    }

    .badge {
      display: inline-block;
      font-size: 12px;
      padding: 2px 8px;
      border-radius: 9999px;
      border: 1px solid #e5e7eb;
      color: #374151;
      background: #f9fafb;
    }

    /* ========== Buttons (bulletproof) ========== */
    .btn-wrap {
      margin: 16px 0 8px 0;
    }

    .btn-td {
      border-radius: 6px;
      text-align: center;
    }

    .btn-a {
      display: inline-block;
      font-weight: 600;
      text-decoration: none;
      border-radius: 6px;
      padding: 10px 16px;
      line-height: 1.2;
      border: 1px solid transparent;
      font-family: Helvetica, Arial, system-ui, -apple-system, Segoe UI, Roboto, sans-serif;
    }

    .btn-primary {
      background-color: #16a34a;
      border-color: #16a34a;
      color: #ffffff !important;
    }

    .btn-secondary {
      background-color: #e5e7eb;
      border-color: #d1d5db;
      color: #111827 !important;
    }

    .btn-danger {
      background-color: #dc2626;
      border-color: #b91c1c;
      color: #ffffff !important;
    }

    .btn-ghost {
      background-color: #ffffff;
      border-color: #d1d5db;
      color: #111827 !important;
    }

    /* ========== Grid (order summary) ========== */
    .grid {
      width: 100%;
    }

    .grid td {
      padding: 6px 0;
      vertical-align: top;
    }

    .grid .k {
      color: #6b7280;
      width: 42%;
    }

    .grid .v {
      color: #111827;
      width: 58%;
      font-weight: 600;
    }

    /* ========== Responsive ========== */
    @media only screen and (max-width:640px) {
      .container {
        width: 100% !important;
      }

      .wrapper {
        padding: 12px !important;
      }

      .text-right {
        text-align: left !important;
      }

      .btn-a {
        width: 100% !important;
      }
    }

    /* Outlook */
    .ExternalClass {
      width: 100%;
    }

    .ExternalClass,
    .ExternalClass p,
    .ExternalClass span,
    .ExternalClass font,
    .ExternalClass td,
    .ExternalClass div {
      line-height: 100%;
    }

    .apple-link a,
    #MessageViewBody a {
      color: inherit;
      text-decoration: none;
    }
  </style>
</head>

<body>

  {{-- Preheader: short plain text shown in inbox preview; hide visually --}}
  <div class="preheader"
    style="display:none!important; visibility:hidden; mso-hide:all; opacity:0; color:transparent; height:0; width:0; overflow:hidden;">
    {{ \Illuminate\Support\Str::limit(strip_tags($content ?? ''), 130) }}
  </div>

  <table border="0" cellpadding="0" cellspacing="0" class="body" role="presentation" style="width:100%;">
    <tr>
      <td>&nbsp;</td>
      <td class="container" style="padding:24px 12px;">
        <div class="content">

          {{-- Card --}}
          <table class="main" role="presentation">
            <tr>
              <td class="wrapper">

                {{-- Logo (optional) --}}
                @if (!empty($logoBase64))
                  <table role="presentation" width="100%">
                    <tr>
                      <td class="text-center">
                        <img alt="Logo" src="{{ $logoBase64 }}"
                          style="display:block; margin:0 auto; max-width:180px; height:auto;">
                      </td>
                    </tr>
                  </table>
                  <div class="spacer24">&nbsp;</div>
                @endif

                {{-- Subject (visual heading inside body) --}}
                @if (!empty($subject))
                  <h1 style="margin:0 0 4px 0; font-size:20px; line-height:1.3; font-weight:800; color:#111827;">
                    {{ $subject }}
                  </h1>
                @endif

                {{-- Tenant badge (optional) --}}
                @if (!empty($tenant?->database))
                  <div style="margin:8px 0 16px 0;">
                    <span class="badge">テナント: {{ $tenant->database }}</span>
                  </div>
                @else
                  <div class="spacer24">&nbsp;</div>
                @endif

                {{-- Main content (HTML allowed) --}}
                <div style="color:#111827;">
                  {!! nl2br(e($content)) !!}
                </div>

                {{-- ===== Buttons (array) ===== --}}
                @if (!empty($buttons ?? []))
                  <table border="0" cellpadding="0" cellspacing="0" class="btn-wrap" role="presentation">
                    <tr>
                      @foreach ($buttons as $btn)
                        @php
                          $style = $btn['style'] ?? 'primary';
                          $target = $btn['target'] ?? '_blank';
                          $class = match ($style) {
                              'danger' => 'btn-a btn-danger',
                              'secondary' => 'btn-a btn-secondary',
                              'ghost' => 'btn-a btn-ghost',
                              default => 'btn-a btn-primary',
                          };
                        @endphp
                        <td style="padding:4px 8px 4px 0;">
                          <table border="0" cellpadding="0" cellspacing="0" role="presentation">
                            <tr>
                              <td class="btn-td">
                                <a class="{{ $class }}" href="{{ $btn['url'] }}" target="{{ $target }}">
                                  {{ $btn['label'] }}
                                </a>
                              </td>
                            </tr>
                          </table>
                        </td>
                      @endforeach
                    </tr>
                  </table>

                  {{-- Plaintext fallbacks for clients that strip styles --}}
                  <div class="muted text-xs" style="margin-top:6px;">
                    @foreach ($buttons as $btn)
                      <div>▸ {{ $btn['label'] }}:
                        <span style="word-break:break-all">{{ $btn['url'] }}</span>
                      </div>
                    @endforeach
                  </div>
                @endif

                {{-- ===== Optional: Order summary (no JS/CSS frameworks) ===== --}}
                @php
                  // Pull from $meta_data if present (mirror your A4 view keys)
                  $md = is_array($meta_data ?? null) ? $meta_data : [];
                  $order = $md['order'] ?? null;
                @endphp

                @if (!empty($order))
                  <div class="spacer24">&nbsp;</div>
                  <h2 style="margin:0 0 8px 0; font-size:16px; line-height:1.3; font-weight:700;">
                    {{ tenant_trans('invoice.text_001') }}</h2>

                  <table class="grid" role="presentation">
                    <tr>
                      <td class="k">{{ tenant_trans('invoice.text_002') }}</td>
                      <td class="v">{{ $order['order_no'] ?? '—' }}</td>
                    </tr>
                    <tr>
                      <td class="k">{{ tenant_trans('invoice.text_003') }}</td>
                      <td class="v">
                        {{ \Illuminate\Support\Str::of($order['created_at'] ?? '—')->replace('T', ' ') }}</td>
                    </tr>
                    <tr>
                      <td class="k">{{ tenant_trans('invoice.text_004') }}</td>
                      <td class="v">{{ \Illuminate\Support\Str::of($order['final_approval_date'] ?? '—') }}</td>
                    </tr>
                    <tr>
                      <td class="k">{{ tenant_trans('invoice.text_005') }}</td>
                      <td class="v">
                        {{ is_numeric($order['total_cost'] ?? null) ? number_format($order['total_cost']) . '円' : '—' }}
                      </td>
                    </tr>
                    <tr>
                      <td class="k">{{ tenant_trans('invoice.text_006') }}</td>
                      <td class="v">{{ $order['total_tax'] ?? '—' }}</td>
                    </tr>
                  </table>

                  {{-- Minimal items table (first few rows only to keep email compact) --}}
                  @php
                    $products = isset($order['products']) && is_array($order['products']) ? $order['products'] : [];
                    $preview = array_slice($products, 0, 5);
                  @endphp

                  @if (!empty($preview))
                    <div class="spacer24">&nbsp;</div>
                    <table border="0" cellpadding="0" cellspacing="0" role="presentation"
                      style="width:100%; border:1px solid #e5e7eb; border-radius:8px; overflow:hidden;">
                      <thead>
                        <tr style="background:#f9fafb; color:#374151;">
                          <th align="left" style="padding:8px 10px; font-size:12px;">
                            {{ tenant_trans('invoice.text_007') }}</th>
                          <th align="right" style="padding:8px 10px; font-size:12px;">
                            {{ tenant_trans('invoice.price') }}</th>
                          <th align="right" style="padding:8px 10px; font-size:12px;">
                            {{ tenant_trans('invoice.quantity') }}</th>
                          <th align="right" style="padding:8px 10px; font-size:12px;">
                            {{ tenant_trans('invoice.text_010') }}</th>
                        </tr>
                      </thead>
                      <tbody>
                        @foreach ($preview as $p)
                          <tr style="border-top:1px solid #f1f5f9;">
                            <td style="padding:8px 10px; font-size:14px;">{{ $p['product']['product_name'] ?? '—' }}
                            </td>
                            <td align="right" style="padding:8px 10px; font-size:14px;">
                              @php $price = $p['price'] ?? null; @endphp
                              {{ is_numeric($price) ? number_format($price) . '円' : '—' }}
                            </td>
                            <td align="right" style="padding:8px 10px; font-size:14px;">{{ $p['quantity'] ?? '—' }}
                            </td>
                            <td align="right" style="padding:8px 10px; font-size:14px;">
                              {{ $p['delivery_date'] ?? '—' }}</td>
                          </tr>
                        @endforeach
                      </tbody>
                    </table>

                    @if (count($products) > 5)
                      <p class="muted text-xs" style="margin-top:6px;">他 {{ count($products) - 5 }} 件...</p>
                    @endif
                  @endif
                @endif

                <div class="spacer24">&nbsp;</div>

                {{-- Footer note --}}
                <p class="muted text-xs" style="margin:0;">{{ tenant_trans('invoice.text_011') }}</p>

              </td>
            </tr>
          </table>
          {{-- /Card --}}

        </div>
      </td>
      <td>&nbsp;</td>
    </tr>
  </table>
</body>

</html>
