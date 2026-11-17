{{-- Estimation d'un rendez-vous : la même au récapitulatif et sur la fiche (revue Pat, D4).
     $estimation (App\Support\Estimation), $typePrix (App\Enums\TypePrix), $nomService. --}}
@php
    use App\Enums\TypePrix;
    use App\Support\Format;
    $aPartirDe = $typePrix === TypePrix::APartirDe ? 'à partir de ' : '';
    $sansMontant = $typePrix === TypePrix::SurSoumission ? 'sur soumission' : 'prix donné par le garage';
@endphp
<dl class="max-w-md divide-y divide-separateur rounded-xl border border-separateur">
    <div class="flex justify-between gap-4 px-4 py-2"><dt>{{ $nomService }}</dt>
        <dd class="text-right">{{ $estimation->prixServiceCents !== null ? $aPartirDe.Format::montant($estimation->prixServiceCents) : $sansMontant }}</dd></div>
    <div class="flex justify-between gap-4 px-4 py-2"><dt>Déplacement</dt>
        <dd class="text-right">{{ match (true) { $estimation->fraisDeplacementCents === null => 'à confirmer', $estimation->fraisDeplacementCents === 0 => 'gratuit', default => Format::montant($estimation->fraisDeplacementCents) } }}</dd></div>
    @if ($estimation->prixServiceCents !== null && $estimation->estComplete())
        @if ($estimation->taux)
            <div class="flex justify-between gap-4 px-4 py-2"><dt>TPS ({{ Format::taux($estimation->taux['tps']) }})</dt><dd>{{ Format::montant($estimation->tps()) }}</dd></div>
            <div class="flex justify-between gap-4 px-4 py-2"><dt>TVQ ({{ Format::taux($estimation->taux['tvq']) }})</dt><dd>{{ Format::montant($estimation->tvq()) }}</dd></div>
        @endif
        <div class="flex justify-between gap-4 px-4 py-2 font-bold"><dt>Total estimé</dt><dd class="text-right">{{ $aPartirDe }}{{ Format::montant($estimation->total()) }}</dd></div>
    @else
        <div class="flex justify-between gap-4 px-4 py-2 font-bold"><dt>Total</dt><dd class="text-right">donné par le garage</dd></div>
    @endif
</dl>
<p class="font-semibold text-texte-2">Estimation — paiement sur place, aucun paiement en ligne.</p>
