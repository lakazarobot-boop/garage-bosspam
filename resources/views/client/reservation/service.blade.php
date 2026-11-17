@php use App\Enums\ModeConfirmation; use App\Support\Format; @endphp
<x-etape-reservation etape="service" :en-modification="$enModification">
    <form method="POST" action="{{ route('client.reservation.enregistrer', 'service') }}" class="space-y-6" novalidate>
        @csrf
        <fieldset class="space-y-3">
            <legend class="text-lg font-bold">Quel service ?</legend>
            @foreach ($services as $service)
                @php
                    $reprise = $service->estSuspendu() ? $service->suspended_until->copy()->addDay() : null;
                    $impossible = $reprise && $reprise->gt($dernierJour);
                @endphp
                <label class="flex items-start gap-3 rounded-2xl border border-separateur bg-carte p-5 shadow-douce has-[:checked]:border-marque has-[:checked]:bg-pastille {{ $impossible ? 'opacity-80' : '' }}">
                    <input type="radio" name="service" value="{{ $service->slug }}" class="mt-1 size-5 shrink-0 accent-marque"
                           @checked(old('service', $brouillon['service'] ?? null) === $service->slug) @disabled($impossible)>
                    <span class="space-y-1">
                        <span class="block text-lg font-bold">{{ $service->name }}</span>
                        @if ($service->description)<span class="block text-texte-2">{{ $service->description }}</span>@endif
                        <span class="block text-texte-2">Environ {{ Format::duree($service->duration_minutes) }}@if ($service->prixPourClient()) · {{ $service->prixPourClient() }}@endif</span>
                        @if ($service->approval_mode === ModeConfirmation::Manuelle)
                            <span class="block text-sm font-semibold text-proposition">Le garage confirme ce rendez-vous lui-même.</span>
                        @endif
                        @if ($reprise)
                            <span class="block text-sm font-semibold text-attente">{{ $service->suspension_message ?: 'Service suspendu pour le moment.' }}
                                {{ $impossible ? '' : 'Réservable à partir du '.Format::date($reprise).'.' }}</span>
                        @endif
                    </span>
                </label>
            @endforeach
        </fieldset>
        <x-bouton type="submit">Continuer <x-icone nom="chevron-right" /></x-bouton>
    </form>
</x-etape-reservation>
