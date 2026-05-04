<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta content="width=device-width, initial-scale=1.0" name="viewport" />
  <title>{{ config('app.name', 'Laravel') }}</title>
  <!-- Styles / Scripts -->
  @vite(['resources/css/app.css', 'resources/js/app.js'])

  <style>
    @keyframes floaty {
      0% {
        transform: translateY(0);
      }

      50% {
        transform: translateY(-10px);
      }

      100% {
        transform: translateY(0);
      }
    }

    .bubble {
      animation: floaty 3s ease-in-out infinite;
      transition: 0.3s ease, box-shadow 0.3s ease;
    }

    .bubble:hover {
      transform: scale(1.08);
      box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
      animation-play-state: paused;
    }

    .icon-img {
      filter: grayscale(100%) brightness(0.5);
      transition: filter 0.3s ease;
    }

    .bubble:hover .icon-img {
      filter: grayscale(0%) brightness(1);
    }
  </style>
</head>

<body class="flex min-h-screen items-center justify-center bg-gray-100 text-gray-800">

  <div class="text-center">
    <h1 class="mb-4 text-4xl font-bold">{{ tenant_trans('welcome.text_001') }}</h1>
    <p class="mb-10 text-gray-500">{{ tenant_trans('welcome.text_002') }}</p>

    <div class="grid grid-cols-3 justify-center gap-8">
      @foreach ($tenants as $tenant)
        <a href="/backend/{{ $tenant->domain }}/login">
          <div
            class="bubble flex h-28 w-28 cursor-pointer flex-col items-center justify-center rounded-full bg-white shadow-md">
            <img class="icon-img mb-2 h-8 w-8" src="/tenant/logo/{{ $tenant->domain }}/{{ basename($tenant->logo) }}" />
            <span class="text-sm font-medium"> {{ $tenant->domain }}</span>
          </div>
        </a>
      @endforeach
    </div>
  </div>

</body>

</html>
