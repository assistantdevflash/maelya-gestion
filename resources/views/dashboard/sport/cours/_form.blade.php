@php
    /** @var \App\Models\SportCours|null $cours */
    $cours = $cours ?? null;
    $action = $cours ? route('dashboard.sport.cours.update', $cours) : route('dashboard.sport.cours.store');
    $method = $cours ? 'PUT' : 'POST';
    $heure = $cours?->heure_debut ? substr((string) $cours->heure_debut, 0, 5) : '18:00';
@endphp

<form method="POST" data-ajax action="{{ $action }}" class="grid gap-3 sm:grid-cols-4">
    @csrf
    @if($method !== 'POST')
        @method($method)
    @endif

    <div class="sm:col-span-2">
        <label class="form-label" for="c-nom-{{ $cours?->id ?? 'new' }}">Nom du cours *</label>
        <input id="c-nom-{{ $cours?->id ?? 'new' }}" name="nom" value="{{ old('nom', $cours?->nom) }}" required
               placeholder="Crossfit" class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
    </div>
    <div>
        <label class="form-label" for="c-jour-{{ $cours?->id ?? 'new' }}">Jour *</label>
        <select id="c-jour-{{ $cours?->id ?? 'new' }}" name="jour_semaine" required
                class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
            @foreach(\App\Models\SportCours::JOURS as $numero => $libelle)
                <option value="{{ $numero }}" @selected((int) old('jour_semaine', $cours?->jour_semaine ?? now()->isoWeekday()) === $numero)>{{ $libelle }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="form-label" for="c-heure-{{ $cours?->id ?? 'new' }}">Heure *</label>
        <input id="c-heure-{{ $cours?->id ?? 'new' }}" type="time" name="heure_debut" value="{{ old('heure_debut', $heure) }}" required
               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
    </div>
    <div>
        <label class="form-label" for="c-duree-{{ $cours?->id ?? 'new' }}">Durée (min)</label>
        <input id="c-duree-{{ $cours?->id ?? 'new' }}" type="number" name="duree_minutes" min="15" max="300"
               value="{{ old('duree_minutes', $cours?->duree_minutes ?? 45) }}"
               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
    </div>
    <div>
        <label class="form-label" for="c-capacite-{{ $cours?->id ?? 'new' }}">Places *</label>
        <input id="c-capacite-{{ $cours?->id ?? 'new' }}" type="number" name="capacite" min="1" max="200"
               value="{{ old('capacite', $cours?->capacite ?? 15) }}" required
               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
    </div>
    <div>
        <label class="form-label" for="c-salle-{{ $cours?->id ?? 'new' }}">Salle</label>
        <input id="c-salle-{{ $cours?->id ?? 'new' }}" name="salle" value="{{ old('salle', $cours?->salle) }}"
               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
    </div>
    <div>
        <label class="form-label" for="c-coach-{{ $cours?->id ?? 'new' }}">Coach</label>
        <select id="c-coach-{{ $cours?->id ?? 'new' }}" name="coach_id"
                class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
            <option value="">Non assigné</option>
            @foreach($coachs as $coach)
                <option value="{{ $coach->id }}" @selected(old('coach_id', $cours?->coach_id) === $coach->id)>{{ $coach->nom_complet }}</option>
            @endforeach
        </select>
    </div>
    <div class="flex items-end sm:col-span-4">
        <button type="submit" class="btn-primary w-full sm:w-auto">{{ $cours ? 'Enregistrer' : 'Ajouter' }}</button>
    </div>
</form>
