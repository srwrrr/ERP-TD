<script setup lang="ts">
import FormField from '@/components/app/FormField.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

interface Perm {
    id: number;
    action: string;
    label: string;
}
interface Screen {
    name: string;
    slug: string;
    permissions: Perm[];
}
interface Mod {
    name: string;
    slug: string;
    screens: Screen[];
}

const props = defineProps<{
    role: { id: number; name: string; slug: string; description: string | null; is_system: boolean; is_default: boolean } | null;
    matrix: Mod[];
    granted: number[];
    scopes: Record<number, Scope>;
}>();

type Scope = 'own' | 'branch' | 'all';
const SCOPES: { value: Scope; label: string }[] = [
    { value: 'own', label: 'Own records' },
    { value: 'branch', label: 'My branches' },
    { value: 'all', label: 'All branches' },
];

const form = useForm({
    name: props.role?.name ?? '',
    description: props.role?.description ?? '',
    is_default: props.role?.is_default ?? false,
    permission_ids: [...props.granted] as number[],
    scopes: { ...props.scopes } as Record<number, Scope>,
});

/** The scope shown for a screen: its granted permissions' common scope, or 'branch' when they differ / none are granted. */
function screenScope(s: Screen): Scope {
    const used = new Set(s.permissions.filter((p) => selected.value.has(p.id)).map((p) => form.scopes[p.id] ?? 'branch'));

    return used.size === 1 ? ([...used][0] as Scope) : 'branch';
}

function setScreenScope(s: Screen, scope: Scope) {
    const next = { ...form.scopes };
    s.permissions.forEach((p) => (next[p.id] = scope));
    form.scopes = next;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'ACL', href: '/modules/acl/role-management' },
    { title: 'Role Management', href: route('acl.roles.index') },
    { title: props.role ? `Edit ${props.role.name}` : 'Add role', href: '#' },
];

const selected = computed(() => new Set(form.permission_ids));
const totalPerms = computed(() => props.matrix.flatMap((m) => m.screens.flatMap((s) => s.permissions)).length);

/** Distinct action columns of a module, CRUD first. */
function columns(m: Mod): string[] {
    const order = ['view', 'create', 'update', 'delete'];
    const all = [...new Set(m.screens.flatMap((s) => s.permissions.map((p) => p.action)))];

    return [...order.filter((a) => all.includes(a)), ...all.filter((a) => !order.includes(a))];
}

const find = (s: Screen, action: string) => s.permissions.find((p) => p.action === action);

function set(ids: number[], on: boolean) {
    const next = new Set(form.permission_ids);
    ids.forEach((id) => (on ? next.add(id) : next.delete(id)));
    form.permission_ids = [...next];
}

const screenIds = (s: Screen) => s.permissions.map((p) => p.id);
const moduleIds = (m: Mod) => m.screens.flatMap(screenIds);
const allOn = (ids: number[]) => ids.length > 0 && ids.every((id) => selected.value.has(id));

function submit() {
    if (props.role) form.put(route('acl.roles.update', props.role.id));
    else form.post(route('acl.roles.store'));
}
</script>

<template>
    <Head :title="role ? 'Edit role' : 'Add role'" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <form class="flex flex-1 flex-col gap-5 p-4" @submit.prevent="submit">
            <PageHeader
                :title="role ? `Edit role: ${role.name}` : 'Add role'"
                :description="`${form.permission_ids.length} of ${totalPerms} permissions selected`"
            >
                <Button variant="outline" as-child type="button"><Link :href="route('acl.roles.index')">Cancel</Link></Button>
                <Button type="submit" :disabled="form.processing">Save role</Button>
            </PageHeader>

            <div class="grid gap-4 rounded-xl border bg-card p-4 shadow-sm md:grid-cols-2">
                <FormField label="Name" :error="form.errors.name" required>
                    <Input v-model="form.name" placeholder="e.g. Store Keeper" />
                </FormField>
                <FormField label="Description" :error="form.errors.description">
                    <Input v-model="form.description" placeholder="What is this role for?" />
                </FormField>
                <label class="flex items-center gap-2 text-sm md:col-span-2">
                    <input v-model="form.is_default" type="checkbox" class="size-4 rounded border-input" />
                    Default role (suggested for new users)
                </label>
            </div>

            <p v-if="form.errors.permission_ids" class="text-sm text-destructive">{{ form.errors.permission_ids }}</p>

            <section v-for="m in matrix" :key="m.slug" class="overflow-hidden rounded-xl border bg-card shadow-sm">
                <header class="flex items-center justify-between border-b bg-muted/40 px-4 py-2.5">
                    <h2 class="font-medium">{{ m.name }}</h2>
                    <label class="flex items-center gap-2 text-xs text-muted-foreground">
                        <input
                            type="checkbox"
                            class="size-4 rounded border-input"
                            :checked="allOn(moduleIds(m))"
                            @change="set(moduleIds(m), ($event.target as HTMLInputElement).checked)"
                        />
                        Select all in module
                    </label>
                </header>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-xs uppercase tracking-wide text-muted-foreground">
                                <th class="px-4 py-2 font-medium">Screen</th>
                                <th v-for="a in columns(m)" :key="a" class="px-3 py-2 text-center font-medium capitalize">
                                    {{ a.replace('-', ' ') }}
                                </th>
                                <th class="px-3 py-2 text-center font-medium">All</th>
                                <th class="px-3 py-2 text-left font-medium">Data scope</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="s in m.screens" :key="s.slug" class="border-t">
                                <td class="px-4 py-2.5 font-medium">{{ s.name }}</td>
                                <td v-for="a in columns(m)" :key="a" class="px-3 py-2.5 text-center">
                                    <input
                                        v-if="find(s, a)"
                                        type="checkbox"
                                        class="size-4 rounded border-input"
                                        :checked="selected.has(find(s, a)!.id)"
                                        @change="set([find(s, a)!.id], ($event.target as HTMLInputElement).checked)"
                                    />
                                    <span v-else class="text-muted-foreground/40">–</span>
                                </td>
                                <td class="px-3 py-2.5 text-center">
                                    <input
                                        type="checkbox"
                                        class="size-4 rounded border-input"
                                        :checked="allOn(screenIds(s))"
                                        @change="set(screenIds(s), ($event.target as HTMLInputElement).checked)"
                                    />
                                </td>
                                <td class="px-3 py-2.5">
                                    <select
                                        class="h-8 rounded-md border border-input bg-background px-2 text-xs disabled:opacity-40"
                                        :disabled="!screenIds(s).some((id) => selected.has(id))"
                                        :value="screenScope(s)"
                                        :aria-label="`Data scope for ${s.name}`"
                                        @change="setScreenScope(s, ($event.target as HTMLSelectElement).value as Scope)"
                                    >
                                        <option v-for="o in SCOPES" :key="o.value" :value="o.value">{{ o.label }}</option>
                                    </select>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </form>
    </AppLayout>
</template>
