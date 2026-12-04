@extends('layouts.admin')

@section('title', 'Modifier le type d\'établissement')

@section('content')
<div class="max-w-3xl mx-auto space-y-6">
    {{-- Breadcrumb --}}
    <nav class="flex items-center gap-2 text-sm text-gray-500 dark:text-slate-400">
        <a href="{{ route('admin.etablissement-types.index') }}" class="hover:text-primary-600 dark:hover:text-primary-400 transition-colors">Types d'établissements</a>
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
        <span class="text-gray-900 dark:text-white font-medium">Modifier</span>
    </nav>

    {{-- Header --}}
    <div>
        <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">
            Modifier le type d'établissement
        </h1>
        <p class="text-gray-500 dark:text-slate-400 mt-1">
            {{ $etablissementType->libelle }}
        </p>
    </div>

    {{-- Formulaire --}}
    <form method="POST" action="{{ route('admin.etablissement-types.update', $etablissementType) }}" class="card">
        @csrf
        @method('PUT')
        <div class="card-body space-y-6">
            {{-- Libellé --}}
            <div>
                <label class="form-label">Libellé *</label>
                <input type="text" name="libelle" value="{{ old('libelle', $etablissementType->libelle) }}" required autofocus maxlength="200"
                       class="form-input @error('libelle') border-red-400 @enderror"
                       placeholder="Ex: Espace bien-être">
                @error('libelle')
                    <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
                <p class="mt-1 text-xs text-gray-500 dark:text-slate-400">Nom affiché dans les formulaires</p>
            </div>

            {{-- Code --}}
            <div>
                <label class="form-label">Code technique *</label>
                <input type="text" name="code" value="{{ old('code', $etablissementType->code) }}" required maxlength="100"
                       class="form-input @error('code') border-red-400 @enderror"
                       placeholder="Ex: espace_bien_etre">
                @error('code')
                    <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
                <p class="mt-1 text-xs text-gray-500 dark:text-slate-400">Identifiant unique utilisé dans la base de données</p>
            </div>

            @if($moduleColumn ?? false)
            {{-- Module métier --}}
            <div>
                <label class="form-label">Module métier</label>
                <select name="module_metier" class="form-input @error('module_metier') border-red-400 @enderror">
                    <option value="">Aucun module spécifique</option>
                    @foreach($modules ?? [] as $module)
                        <option value="{{ $module['code'] }}" @selected(old('module_metier', $etablissementType->module_metier) === $module['code'])>
                            {{ $module['libelle'] }}
                        </option>
                    @endforeach
                </select>
                @error('module_metier')
                    <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
                <p class="mt-1 text-xs text-gray-500 dark:text-slate-400">
                    Ajoute des écrans dédiés aux établissements de ce type. Laissez vide pour un fonctionnement standard.
                </p>
            </div>
            @endif

            {{-- Position --}}
            <div>
                <label class="form-label">Position d'affichage</label>
                <input type="number" name="position" value="{{ old('position', $etablissementType->position) }}" min="0" max="999"
                       class="form-input @error('position') border-red-400 @enderror">
                @error('position')
                    <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
                <p class="mt-1 text-xs text-gray-500 dark:text-slate-400">Ordre d'affichage dans la liste (0 = en premier)</p>
            </div>

            {{-- Actif --}}
            <div class="flex items-center gap-3">
                <input type="checkbox" id="actif" name="actif" value="1" {{ old('actif', $etablissementType->actif) ? 'checked' : '' }}
                       class="w-4 h-4 text-primary-600 bg-gray-100 dark:bg-slate-700 border-gray-300 dark:border-slate-600 rounded focus:ring-primary-500 dark:focus:ring-primary-600">
                <label for="actif" class="text-sm font-medium text-gray-700 dark:text-slate-200">Type actif (visible dans les formulaires)</label>
            </div>
        </div>

        {{-- Actions --}}
        <div class="card-footer flex items-center justify-end gap-3">
            <a href="{{ route('admin.etablissement-types.index') }}" class="btn-ghost">
                Annuler
            </a>
            <button type="submit" class="btn-primary">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                Enregistrer les modifications
            </button>
        </div>
    </form>
</div>
@endsection
