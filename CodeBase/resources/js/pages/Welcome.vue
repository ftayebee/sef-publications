<script setup lang="ts">
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Button } from '@/components/ui/button';
import type { SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * Entry page for the administration application. The public marketing
 * website is a later module; this page only routes people to sign in.
 */
const page = usePage<SharedData>();
const user = computed(() => page.props.auth?.user);
</script>

<template>
    <Head title="Sign in" />

    <div class="flex min-h-svh flex-col bg-navy text-white">
        <header class="mx-auto flex w-full max-w-6xl items-center justify-between px-6 py-6">
            <div class="flex items-center gap-3">
                <AppLogoIcon class="size-9 rounded-md ring-1 ring-white/15" />
                <span class="text-lg font-semibold tracking-tight">SEF Exam Care</span>
            </div>
            <Button v-if="user" as-child variant="secondary">
                <Link :href="route('dashboard')">Open dashboard</Link>
            </Button>
            <Button v-else as-child variant="secondary">
                <Link :href="route('login')">Log in</Link>
            </Button>
        </header>

        <main class="mx-auto flex w-full max-w-6xl flex-1 flex-col justify-center px-6 pb-24 pt-10">
            <h1 class="max-w-3xl text-4xl font-semibold leading-[1.1] tracking-tight sm:text-5xl md:text-6xl">
                The question bank behind every <span class="text-brand">SEF</span> exam.
            </h1>
            <p class="mt-6 max-w-xl text-lg leading-8 text-slate-300">
                Teachers write MCQ and creative questions, administrators review them, and approved questions are assembled into sets for model tests and exams.
            </p>
            <div class="mt-9 flex flex-wrap gap-3">
                <Button as-child size="lg" class="bg-brand text-navy hover:bg-brand/90">
                    <Link :href="user ? route('dashboard') : route('login')">{{ user ? 'Go to your dashboard' : 'Log in to continue' }}</Link>
                </Button>
            </div>
            <p class="mt-6 text-sm text-slate-400">Teacher and administrator accounts are created by an administrator.</p>
        </main>

        <footer class="mx-auto w-full max-w-6xl px-6 py-6 text-sm text-slate-400">sefexamcare.com</footer>
    </div>
</template>
