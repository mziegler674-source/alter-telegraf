{{-- Inhalt des Detaildialogs einer Buchung (Variable b aus x-for). --}}
@php($ic = 'mt-2 w-full rounded-xl border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-3 text-[#211f1b] outline-none transition placeholder:text-[#756f64]/50 focus:border-[#b08a4a] disabled:opacity-60')
<div class="grid gap-6 lg:grid-cols-2">
    <div>
        <p class="text-xs font-bold uppercase tracking-wider text-[#756f64]">Übersicht</p>
        <dl class="mt-3 space-y-2 text-sm">
            <template x-for="[label, value] in overview(b)" :key="label">
                <div class="flex justify-between gap-6"><dt class="text-[#756f64]" x-text="label"></dt><dd class="text-right font-semibold" x-text="value"></dd></div>
            </template>
        </dl>

        <template x-if="b.paymentMethod === 'CARD_GUARANTEE'">
            <div class="mt-4 rounded-xl border border-[#211f1b]/10 bg-white p-4 text-sm">
                <p class="text-xs font-bold uppercase tracking-wider text-[#756f64]">Kreditkartengarantie</p>
                <dl class="mt-2 space-y-1">
                    <template x-for="[label, value] in paymentRows(b)" :key="label">
                        <div class="flex justify-between gap-6"><dt class="text-[#756f64]" x-text="label"></dt><dd class="break-all text-right font-mono text-xs" x-text="value"></dd></div>
                    </template>
                </dl>
                <p class="mt-3 text-xs text-[#756f64]">Kartennummer, Prüfziffer und Ablaufdatum werden nicht gespeichert.</p>
            </div>
        </template>

        <div class="mt-4 rounded-xl border border-[#211f1b]/10 bg-white p-4 text-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-[#756f64]">Stornobedingungen dieser Buchung</p>
            <template x-if="b.cancellation"><ul class="mt-2 space-y-1 leading-6"><template x-for="zeile in b.cancellation.text" :key="zeile"><li x-text="zeile"></li></template></ul></template>
            <template x-if="b.cancellation && b.cancellation.freeUntilDate"><p class="mt-2 text-[#756f64]" x-text="`Kostenfrei bis einschließlich ${formatDate(b.cancellation.freeUntilDate)}.`"></p></template>
            <template x-if="b.cancellation && b.cancellationToday && b.status !== 'CANCELLED'">
                <p class="mt-3 font-semibold" :class="b.cancellationToday.free ? 'text-[#315c45]' : 'text-red-700'" x-text="`Stornierung heute: ${b.cancellationToday.free ? 'kostenfrei' : formatMoney(b.cancellationToday.amount)}`"></p>
            </template>
            <template x-if="!b.cancellation"><p class="mt-2 text-[#756f64]">Für diese Buchung wurden keine Bedingungen gespeichert. Sie stammt aus der Zeit vor der Einführung der Stornobedingungen.</p></template>
        </div>

        <template x-if="b.channelSync">
            <div class="mt-4 rounded-xl border border-[#211f1b]/10 bg-white p-4 text-sm">
                <p class="text-xs font-bold uppercase tracking-wider text-[#756f64]">Vertriebskanal</p>
                <div class="mt-2 flex flex-wrap items-center gap-2">
                    <span :class="syncBadge(b.channelSync.status)" x-text="SYNC_LABELS[b.channelSync.status] ?? b.channelSync.status"></span>
                    <span class="font-mono text-xs text-[#756f64]" x-text="b.channelSync.operation"></span>
                </div>
                <template x-if="b.channelSync.error"><p class="mt-2 text-xs text-red-700" x-text="b.channelSync.error"></p></template>
                <a href="/admin/hotel/kanaele" class="mt-2 inline-block text-xs font-bold text-[#315c45] hover:underline">Zu den Kanälen →</a>
            </div>
        </template>

        <template x-if="b.externalRef">
            <div class="mt-4 rounded-xl border border-[#211f1b]/10 bg-white p-4 text-sm">
                <p class="text-xs font-bold uppercase tracking-wider text-[#756f64]">Externe Reservierung</p>
                <p class="mt-1"><template x-tn="`${b.externalChannel} · `"></template><span class="break-all font-mono text-xs" x-text="b.externalRef"></span></p>
            </div>
        </template>

        <template x-if="b.internalNote">
            <div class="mt-4 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                <p class="text-xs font-bold uppercase tracking-wider">Hinweis</p>
                <p class="mt-1" x-text="b.internalNote"></p>
            </div>
        </template>

        <div class="mt-4 rounded-xl border border-[#211f1b]/10 bg-white p-4 text-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-[#756f64]">Bestätigungs-E-Mail</p>
            <template x-if="b.confirmationMail"><p class="mt-2 font-semibold" x-text="MAIL_STATUS_LABELS[b.confirmationMail.status] ?? b.confirmationMail.status"></p></template>
            <template x-if="b.confirmationMail"><p class="mt-1 break-all text-[#756f64]" x-text="mailLine(b)"></p></template>
            <template x-if="b.confirmationMail && b.confirmationMail.error"><p class="mt-2 text-red-700" x-text="b.confirmationMail.error"></p></template>
            <template x-if="!b.confirmationMail"><p class="mt-2 text-[#756f64]">Noch keine Bestätigung verschickt.</p></template>
        </div>

        <template x-if="b.guestMessage">
            <div class="mt-4 rounded-xl border border-[#211f1b]/10 bg-white p-4 text-sm">
                <p class="text-xs font-bold uppercase tracking-wider text-[#756f64]">Bemerkung des Gastes</p>
                <p class="mt-1 whitespace-pre-wrap" x-text="b.guestMessage"></p>
            </div>
        </template>
    </div>

    <div>
        <p class="text-xs font-bold uppercase tracking-wider text-[#756f64]">Zimmerzuweisung</p>
        <template x-for="room in b.rooms" :key="room.id">
            <div class="mt-3 rounded-xl border border-[#211f1b]/10 bg-white p-4">
                <p class="font-semibold" x-text="roomTypeName(room.roomTypeId)"></p>
                <p class="mt-1 text-sm text-[#756f64]" x-text="roomLine(room)"></p>
                <select x-effect="const v = String(room.roomId ?? ''); assignableRooms(room); $nextTick(() => { $el.value = v })" x-bind:disabled="busy || b.status === 'CANCELLED'" x-on:change="assign(b, room, $event.target.value)" class="{{ $ic }}">
                    <option value="">Noch nicht zugewiesen</option>
                    <template x-for="c in assignableRooms(room)" :key="c.id"><option :value="c.id" x-text="`Zimmer ${c.number} (max. ${c.maxOccupancy})`"></option></template>
                </select>
                <template x-if="assignableRooms(room).length === 0"><p class="mt-2 text-sm text-red-700">Kein geeignetes Zimmer verfügbar.</p></template>
                <template x-if="assignableRooms(room).length > 0"><p class="mt-2 text-xs text-[#756f64]" x-text="`Angezeigt werden nur Zimmer, die vom ${formatDate(b.checkIn)} bis ${formatDate(b.checkOut)} durchgehend frei und geeignet sind.`"></p></template>
            </div>
        </template>

        <div class="mt-5 flex flex-wrap gap-2">
            <template x-if="b.status === 'PENDING'"><x-admin.button x-on:click="confirm(b)" x-bind:disabled="busy">Bestätigen</x-admin.button></template>
            <template x-if="b.status !== 'CANCELLED'"><x-admin.button variant="secondary" x-bind:disabled="busy" x-on:click="resend(b)">Bestätigung erneut senden</x-admin.button></template>
            <template x-if="b.status !== 'CANCELLED'"><x-admin.button variant="danger" x-bind:disabled="busy" x-on:click="cancel(b)">Stornieren</x-admin.button></template>
            <template x-if="['PENDING', 'CONFIRMED'].includes(b.status)"><x-admin.button variant="secondary" x-bind:disabled="busy" x-on:click="noShow(b)">Nichtanreise vermerken</x-admin.button></template>
            <template x-if="b.paymentMethod === 'CARD_GUARANTEE' && !b.payment?.chargedAt && b.paymentStatus === 'PENDING'">
                <p class="w-full rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">Eine Belastung wartet auf die Bestätigung des Gastes. Solange sie offen ist, wird keine zweite ausgelöst.</p>
            </template>
            <template x-if="b.paymentMethod === 'CARD_GUARANTEE' && !b.payment?.chargedAt && b.paymentStatus !== 'PENDING'">
                <x-admin.button variant="danger" x-bind:disabled="busy" x-on:click="belastungVorbereiten(b)" x-text="b.paymentStatus === 'FAILED' ? 'Stornogebühr erneut einziehen …' : 'Stornogebühr einziehen …'"></x-admin.button>
            </template>
            <template x-if="b.paymentMethod === 'CARD_GUARANTEE' && b.payment?.methodRef && !b.payment?.chargedAt">
                <x-admin.button variant="secondary" x-bind:disabled="busy" x-on:click="release(b)">Kartengarantie freigeben</x-admin.button>
            </template>
        </div>
    </div>
</div>
