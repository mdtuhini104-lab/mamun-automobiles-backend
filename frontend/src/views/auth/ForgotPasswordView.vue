<template>
  <main class="flex min-h-screen flex-col justify-center bg-slate-50 px-6 py-12 text-slate-800 lg:px-8">
    <div class="sm:mx-auto sm:w-full sm:max-w-sm">
      <div class="flex justify-center">
        <img src="/logo-dark.png" alt="Mamun Automobiles ERP" class="h-12 w-auto" />
      </div>
      <h1 class="mt-6 text-center text-2xl font-bold leading-9 tracking-tight text-slate-900">
        Reset your password
      </h1>
      <p class="mt-2 text-center text-sm leading-6 text-slate-600">
        Email-based password reset is not available yet. Contact your administrator for help.
      </p>
    </div>

    <section class="mt-10 rounded-lg border border-slate-200 bg-white p-8 shadow-lg sm:mx-auto sm:w-full sm:max-w-sm" aria-labelledby="reset-unavailable-title">
      <div class="rounded-md border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-900" role="status">
        <h2 id="reset-unavailable-title" class="font-semibold">Password reset is temporarily unavailable</h2>
        <p class="mt-1">A secure email delivery service has not been configured, so reset links cannot be sent.</p>
      </div>

      <div class="mt-6 text-center">
        <router-link :to="{ name: 'login' }" class="text-sm font-medium text-indigo-600 hover:text-indigo-500">
          &larr; Back to login
        </router-link>
      </div>
    </section>
  </main>
</template>
