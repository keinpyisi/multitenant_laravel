<!doctype html>
<html lang="ja">

<head>
  <meta charset="utf-8">
  <meta content="ie=edge" http-equiv="x-ua-compatible">
  <meta content="width=device-width, initial-scale=1" name="viewport">
  <title>{{ $subject ?? 'お知らせ' }}</title>
  <style type="text/css">
    body,
    table,
    td,
    a {
      -webkit-text-size-adjust: 100%;
      -ms-text-size-adjust: 100%;
    }

    table,
    td {
      mso-table-lspace: 0pt;
      mso-table-rspace: 0pt;
    }

    img {
      -ms-interpolation-mode: bicubic;
      border: 0;
      height: auto;
      line-height: 100%;
      outline: none;
      text-decoration: none;
    }

    table {
      border-collapse: separate !important;
      width: 100%;
    }

    body {
      margin: 0;
      padding: 0;
      width: 100% !important;
      height: 100% !important;
      background: #F5F7FB;
    }

    .wrapper {
      width: 100%;
      background: #F5F7FB;
      padding: 24px 12px;
    }

    .container {
      width: 640px;
      max-width: 640px;
      margin: 0 auto !important;
    }

    .card {
      background: #ffffff;
      border: 1px solid #E5E7EB;
      border-radius: 16px;
    }

    .pad {
      padding: 24px;
    }

    .sp24 {
      height: 24px;
      line-height: 24px;
      font-size: 0;
    }

    .label {
      color: #2563EB;
      font-size: 12px;
      letter-spacing: .02em;
      font-weight: 700;
    }

    .value {
      color: #0F172A;
      font-size: 14px;
      font-weight: 600;
      line-height: 1.5;
    }

    .muted {
      color: #6B7280;
      font-size: 12px;
      line-height: 1.5;
    }

    .title {
      color: #111827;
      font-size: 18px;
      font-weight: 700;
      line-height: 1.4;
    }

    .cols {
      width: 100%;
    }

    .col {
      vertical-align: top;
      padding: 0;
    }

    .col-pad {
      padding: 8px 12px;
    }

    /* ボタン（色は a のみ） */
    .btn-a {
      display: inline-block;
      text-decoration: none;
      font-weight: 700;
      border-radius: 8px;
      background: #2563EB;
      border: 1px solid #1D4ED8;
      color: #ffffff !important;
      padding: 12px 18px;
      line-height: 1.1;
      font-size: 16px;
    }

    .btn-wrap {
      margin-top: 16px;
      text-align: center;
    }

    @media only screen and (max-width:640px) {
      .container {
        width: 100% !重要;
      }

      .pad {
        padding: 16px !重要;
      }

      .col {
        display: block;
        width: 100% !重要;
      }

      .col-pad {
        padding: 8px 0 !重要;
      }

      .btn-a {
        width: 100% !重要;
        text-align: center !重要;
      }
    }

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

    :root {
      color-scheme: light;
      supported-color-schemes: light;
    }
  </style>
</head>

<body
  style="margin:0; padding:0; background:#F5F7FB; color:#111827; font-family:Helvetica, Arial, 'Hiragino Kaku Gothic ProN', 'Yu Gothic', Meiryo, sans-serif; -webkit-font-smoothing:antialiased;">

  <div style="display:none; max-height:0; overflow:hidden; opacity:0; mso-hide:all;">
    {{ $subject ?? 'お知らせ' }} — システムからの通知です。
  </div>

  @php
    $info = is_array($meta_data['info'] ?? null) ? $meta_data['info'] : [];
    $sys_name = $info['system_name'] ?? '—';
    $message = $info['message'] ?? '—';
    $datetime = $info['datetime'] ?? '—';
    $order_id = $info['order_id'] ?? '—';
    $order_store = $info['order_store'] ?? '—';
    $order_store_no = $info['order_store_no'] ?? '—';
    $hq_deadline = $info['hq_deadline'] ?? '—';
    $supplier_deadline = $info['supplier_deadline'] ?? '—';
    $login_url = $info['login_url'] ?? null;
  @endphp

  <table border="0" cellpadding="0" cellspacing="0" class="wrapper" role="presentation">
    <tr>
      <td align="center">
        <div class="container">
          <table border="0" cellpadding="0" cellspacing="0" class="card" role="presentation">
            <tr>
              <td class="pad">

                @if (!empty($logoBase64))
                  <table role="presentation" width="100%">
                    <tr>
                      <td align="center">
                        <img alt="Logo" src="{{ $logoBase64 }}"
                          style="display:block; margin:0 auto; max-width:180px; height:auto;">
                      </td>
                    </tr>
                  </table>
                  <div class="sp24">&nbsp;</div>
                @endif

                <table role="presentation" width="100%">
                  <tr>
                    <td style="padding:0 0 6px 0">
                      <div class="label">{{ tenant_trans('info.text_001') }}</div>
                      <div class="title" style="margin-top:4px;">{{ $sys_name }}</div>
                    </td>
                  </tr>
                </table>

                <div class="sp24">&nbsp;</div>

                <table border="0" cellpadding="0" cellspacing="0" class="cols" role="presentation">
                  <tr>
                    <td class="col" width="50%">
                      <table role="presentation" width="100%">
                        <tr>
                          <td class="col-pad">
                            <div class="label">{{ tenant_trans('info.text_002') }}</div>
                            <div class="value" style="margin-top:4px;">{{ $order_id }}</div>
                          </td>
                        </tr>
                        <tr>
                          <td class="col-pad">
                            <div class="label">{{ tenant_trans('info.datetime') }}</div>
                            <div class="value" style="margin-top:4px;">{{ $datetime }}</div>
                          </td>
                        </tr>
                        <tr>
                          <td class="col-pad">
                            <div class="label">{{ tenant_trans('info.text_004') }}</div>
                            <div class="value" style="margin-top:4px;">{{ $hq_deadline }}</div>
                          </td>
                        </tr>
                        <tr>
                          <td class="col-pad">
                            <div class="label">{{ tenant_trans('info.text_005') }}</div>
                            <div class="value" style="margin-top:4px;">{{ $supplier_deadline }}</div>
                          </td>
                        </tr>
                        <!-- ▼▼▼ 「ログインページURL」行を削除しました ▼▼▼ -->
                      </table>
                    </td>

                    <td class="col" width="50%">
                      <table role="presentation" width="100%">
                        <tr>
                          <td class="col-pad">
                            <div class="label">{{ tenant_trans('info.text_006') }}</div>
                            <div class="value" style="margin-top:4px;">{{ $order_store_no }}</div>
                          </td>
                        </tr>
                        <tr>
                          <td class="col-pad">
                            <div class="label">{{ tenant_trans('info.text_007') }}</div>
                            <div class="value" style="margin-top:4px;">{{ $order_store }}</div>
                          </td>
                        </tr>

                        <tr>
                          <td class="col-pad">
                            <div class="label">{{ tenant_trans('info.text_008') }}</div>
                            <div class="value" style="margin-top:4px;">{{ $message }}</div>
                          </td>
                        </tr>

                      </table>
                    </td>
                  </tr>
                </table>

                <!-- ▼▼▼ CTAボタン：表の下・中央寄せ・色はaのみ ▼▼▼ -->
                @if ($login_url)
                  <table border="0" cellpadding="0" cellspacing="0" class="btn-wrap" role="presentation"
                    width="100%">
                    <tr>
                      <td align="center" style="padding:8px 0;">
                        <!--[if mso]>
 <v:roundrect arcsize="12%" fillcolor="#2563EB" href="{{ $login_url }}" strokecolor="#1D4ED8" style="height:44px;v-text-anchor:middle;width:260px;" xmlns:v="urn:schemas-microsoft-com:vml">
 <w:anchorlock/>
 <center style="color:#ffffff;font-family:Helvetica, Arial, 'Hiragino Kaku Gothic ProN', 'Yu Gothic', Meiryo, sans-serif;font-size:16px;font-weight:700;">{{ tenant_trans('info.text_009') }}</center>
 </v:roundrect>
 <![endif]-->

                        <!--[if !mso]><!-- -->
                        <a aria-label="{{ tenant_trans('info.text_013') }}" class="btn-a" href="{{ $login_url }}"
                          target="_blank">{{ tenant_trans('info.text_010') }}</a>
                        <!--<![endif]-->
                      </td>
                    </tr>
                  </table>
                @endif
                <!-- ▲▲▲ CTAボタン終わり ▲▲▲ -->

              </td>
            </tr>
          </table>

          <table border="0" cellpadding="0" cellspacing="0" role="presentation" style="margin-top:10px;">
            <tr>
              <td class="muted">{{ tenant_trans('info.text_011') }}</td>
            </tr>
            <tr>
              <td class="muted">{{ tenant_trans('info.text_012') }}</td>
            </tr>
          </table>
        </div>
      </td>
    </tr>
  </table>
</body>

</html>
