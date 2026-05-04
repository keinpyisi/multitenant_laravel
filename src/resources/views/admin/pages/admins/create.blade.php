<x-app-layout>
  <div class="mx-auto max-w-screen-2xl p-4 md:p-6 2xl:p-10">
    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <h2 class="text-2xl font-bold text-gray-800">{{ __('新規クライアント登録') }}</h2>
    </div>

    {{-- Error summary --}}
    @if ($errors->any())
      <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-4">
        <p class="mb-2 font-semibold text-red-700">{{ __('入力内容にエラーがあります。以下を確認してください。') }}</p>
        <ul class="list-inside list-disc text-sm text-red-700">
          @foreach ($errors->keys() as $field)
            <li>
              <a class="underline hover:no-underline" href="#{{ $field }}">{{ $field }}</a>
            </li>
          @endforeach
        </ul>
      </div>
    @endif

    <div class="mt-5 md:col-span-2 md:mt-0">
      <form @submit.prevent="onSubmit" action="{{ route('admin.tenants.store') }}" enctype="multipart/form-data"
        id="create-tenant" method="POST" x-data="AdmincreateTenantForm()" x-init="init()" x-ref="form">

        @csrf

        <div class="shadow-xs rounded-lg border border-gray-100 bg-white px-6 py-6">
          <div class="grid grid-cols-1 gap-8 md:grid-cols-2">
            {{-- Client Information --}}
            <section>
              <h3 class="mb-4 border-b pb-2 text-lg font-semibold text-gray-800">{{ __('クライアント情報') }}
              </h3>
              <div class="space-y-5">
                <x-admin::input-field :value="old('client_name')" autocomplete="organization" class="w-full"
                  description="表示用の正式名称です。" id="client_name" label="{{ __('クライアント名') }}" maxlength="64"
                  name="client_name" placeholder="{{ __('例: アスコン商店') }}" required />

                <x-admin::input-field :value="old('kana')" autocomplete="off" class="w-full" description="全角カタカナを推奨。"
                  id="kana" label="{{ __('フリガナ') }}" maxlength="64" name="kana"
                  placeholder="{{ __('例: アスコンショウテン') }}" required />

                <x-admin::input-field :value="old('account_name')" autocomplete="off" class="w-full"
                  description="半角英小文字・数字・アンダースコアのみ。URLディレクトリとして使用されます。" id="account_name" label="{{ __('アカウント名') }}"
                  maxlength="32" name="account_name" pattern="^[a-z0-9_]+$" placeholder="{{ __('例: ascon_shouten') }}"
                  required />

                {{-- Logo --}}
                <x-admin::input-field accept="image/*" description="PNG/SVG推奨。正方形ロゴだと一覧表示が綺麗です。" id="logo"
                  label="{{ __('ロゴ') }}" name="logo" required type="file" />

                <x-admin::input-field :value="old('homepage')" autocomplete="url" class="w-full"
                  description="フロントサイトから遷移する先のURLです。" id="homepage" label="{{ __('ホームページ') }}" maxlength="200"
                  name="homepage" placeholder="{{ __('例: https://www.ascon.co.jp') }}" type="url" />

                <x-admin::input-field :value="old('support_mail')" autocomplete="email" class="w-full"
                  description="問い合わせ通知の送信先。省略可。" id="support_mail" label="{{ __('お問い合わせメールアドレス') }}" maxlength="120"
                  name="support_mail" placeholder="{{ __('例: support@ascon.co.jp') }}" type="email" />
              </div>
            </section>

            {{-- User Information --}}
            <section>
              <h3 class="mb-4 border-b pb-2 text-lg font-semibold text-gray-800">{{ __('ユーザー情報') }}
              </h3>
              <div class="space-y-5">
                <x-admin::input-field :value="old('login_id')" autocomplete="username" description="英字・数字のみ。大文字/小文字は区別されます。"
                  id="login_id" label="{{ __('ログインID') }}" maxlength="32" name="login_id" pattern="^[A-Za-z0-9]+$"
                  placeholder="{{ __('半角英数字のみ') }}" required />

                <x-admin::input-field :value="old('user_name')" autocomplete="name" id="user_name" label="{{ __('ユーザー名') }}"
                  maxlength="64" name="user_name" required />

                {{-- Password --}}
                <x-admin::password-field autocomplete="new-password" description="英大文字・小文字・数字を組み合わせると安全です。"
                  id="password" label="{{ __('パスワード') }}" name="password" placeholder="{{ __('8文字以上を推奨') }}"
                  required />

                {{-- Password Confirmation --}}
                <x-admin::password-field autocomplete="new-password" id="password_confirmation"
                  label="{{ __('パスワードを再度入力') }}" name="password_confirmation"
                  placeholder="{{ __('確認のため同じパスワードを入力') }}" required />

                <div class="mt-6 rounded-lg border border-red-100 bg-red-50 p-4">
                  <p class="text-sm text-red-600">{{ __('*ログインIDとパスワードは、クライアントページのログインに必要です。安全な場所に保管してください。') }}</p>
                </div>
              </div>
            </section>
          </div>
        </div>
      </form>

      {{-- Actions --}}
      <div class="mt-6 flex justify-end gap-3">
        <x-admin::button :action="[
            'form' => 'create-tenant',
            'label' => '追加',
            'type' => 'submit',
            'icon' => 'fa fa-check',
            'class' =>
                'inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-6 py-2.5 text-sm font-medium text-white shadow-xs transition hover:bg-emerald-700 focus:outline-hidden focus:ring-2 focus:ring-emerald-500',
        ]" />

        <form action="{{ route('admin.tenants.index') }}" class="inline" method="GET">
          <x-admin::button :action="[
              'label' => 'キャンセル',
              'type' => 'submit',
              'icon' => 'fa fa-times',
              'class' =>
                  'inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-6 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus:ring-2 focus:ring-emerald-500',
          ]" />
        </form>
      </div>
    </div>
  </div>
</x-app-layout>
