<x-app-layout background="bg-white dark:bg-gray-900">
  <div class="max-w-9xl mx-auto w-full px-4 py-8 sm:px-6 lg:px-8">

    <div class="m-auto mt-16 max-w-2xl">

      <div class="px-4 text-center">
        <div class="mb-8 inline-flex">
          <img alt="404 illustration" class="dark:hidden" height="176" src="{{ asset('images/404-illustration.svg') }}"
            width="176" />
          <img alt="404 illustration dark" class="hidden dark:block" height="176"
            src="{{ asset('images/404-illustration-dark.svg') }}" width="176" />
        </div>
        <div class="mb-6">Hmm...this page doesn't exist. Try searching for something else!</div>
        <a class="btn bg-indigo-500 text-white hover:bg-indigo-600" href="{{ route('dashboard') }}">Back To
          Dashboard</a>
      </div>

    </div>

  </div>
</x-app-layout>
