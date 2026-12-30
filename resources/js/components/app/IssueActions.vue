<script setup lang="ts">
import FormField from '@/components/app/FormField.vue';
import SelectInput from '@/components/app/SelectInput.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

/** Lifecycle buttons for one quality issue. Only the moves allowed from its current status are shown. */
const props = defineProps<{ issue: { id: number; status: string; rule: string | null }; assignees: { id: number; name: string }[] }>();

const opts = { preserveScroll: true };
const post = (action: string) => router.post(route(`item.quality-issues.${action}`, props.issue.id), {}, opts);

const dialog = ref<'assign' | 'resolve' | 'dismiss' | null>(null);
const form = useForm({ assigned_to: '' as string | number, comment: '', reason: '' });

function open(kind: 'assign' | 'resolve' | 'dismiss') {
    form.reset();
    form.clearErrors();
    dialog.value = kind;
}

function submit() {
    const kind = dialog.value!;
    form.post(route(`item.quality-issues.${kind}`, props.issue.id), { ...opts, onSuccess: () => (dialog.value = null) });
}

const titles = { assign: 'Assign issue', resolve: 'Mark as resolved', dismiss: 'Dismiss issue' };
</script>

<template>
    <div class="flex flex-wrap justify-end gap-1">
        <template v-if="issue.status === 'open'">
            <Button size="sm" variant="outline" @click="open('assign')">Assign</Button>
            <Button size="sm" variant="ghost" @click="open('dismiss')">Dismiss</Button>
        </template>
        <template v-else-if="issue.status === 'in_progress'">
            <Button size="sm" variant="outline" @click="open('resolve')">Resolve</Button>
            <Button size="sm" variant="ghost" @click="open('assign')">Reassign</Button>
        </template>
        <Button v-else-if="issue.status === 'resolved'" size="sm" variant="outline" @click="post('recheck')">Recheck</Button>
        <Button v-else-if="issue.status === 'dismissed'" size="sm" variant="ghost" @click="post('reopen')">Reopen</Button>
    </div>

    <Dialog :open="dialog !== null" @update:open="(v) => !v && (dialog = null)">
        <DialogContent class="max-w-md">
            <DialogHeader>
                <DialogTitle>{{ dialog ? titles[dialog] : '' }}</DialogTitle>
                <DialogDescription>{{ issue.rule }}</DialogDescription>
            </DialogHeader>
            <form class="grid gap-3" @submit.prevent="submit">
                <FormField v-if="dialog === 'assign'" label="Assign to" :error="form.errors.assigned_to" required>
                    <SelectInput v-model="form.assigned_to">
                        <option value="" disabled>Choose a person</option>
                        <option v-for="u in assignees" :key="u.id" :value="u.id">{{ u.name }}</option>
                    </SelectInput>
                </FormField>
                <FormField v-if="dialog === 'resolve'" label="What was fixed (optional)" :error="form.errors.comment">
                    <Input v-model="form.comment" maxlength="500" />
                </FormField>
                <template v-if="dialog === 'dismiss'">
                    <FormField label="Why is this acceptable?" :error="form.errors.reason" required>
                        <Input v-model="form.reason" maxlength="500" placeholder="e.g. Sold in store only, no website copy needed" />
                    </FormField>
                    <p class="text-xs text-muted-foreground">A dismissed issue is not raised again for this item until someone reopens it.</p>
                </template>
                <p v-if="dialog === 'resolve'" class="text-xs text-muted-foreground">
                    Then use Recheck: the issue closes only if the rule now passes.
                </p>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="dialog = null">Cancel</Button>
                    <Button type="submit" :disabled="form.processing">Save</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
