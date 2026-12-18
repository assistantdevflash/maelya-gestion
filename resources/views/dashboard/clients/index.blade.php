<x-dashboard-layout>
@php
    // Repopulation du modal édition après erreur de validation
    $editErrorClientId = ($errors->any() && old('_form') === 'edit') ? old('_client_id') : null;
    $editErrorClient   = $editErrorClientId ? $clients->firstWhere('id', $editErrorClientId) : null;
    if ($editErrorClientId && !$editErrorClient) {
        $editErrorClient = \App\Models\Client::find($editErrorClientId);
    }

    // État initial de la modale d'édition (repli sans JavaScript : retour de
    // validation avec old() ; en AJAX, la modale est alimentée par openEdit()).
    $etatEdition = [
        'id'                       => old('_client_id', $editErrorClient?->id ?? ''),
        'action'                   => $editErrorClient ? route('dashboard.clients.update', $editErrorClient) : '',
        'type_client'              => old('type_client', $editErrorClient?->type_client ?? 'personne_physique'),
        'est_patient'              => (bool) old('est_patient', $editErrorClient?->est_patient ? true : false),
        'prenom'                   => old('prenom', $editErrorClient?->prenom ?? ''),
        'nom'                      => old('nom', $editErrorClient?->nom ?? ''),
        'raison_sociale'           => old('raison_sociale', $editErrorClient?->raison_sociale ?? ''),
        'numero_registre_commerce' => old('numero_registre_commerce', $editErrorClient?->numero_registre_commerce ?? ''),
        'adresse_entreprise'       => old('adresse_entreprise', $editErrorClient?->adresse_entreprise ?? ''),
        'telephone'                => old('telephone', $editErrorClient?->telephone ?? ''),
        'email'                    => old('email', $editErrorClient?->email ?? ''),
        'date_naissance'           => old('date_naissance', $editErrorClient?->date_naissance ?? ''),
        'notes'                    => old('notes', $editErrorClient?->notes ?? ''),
        'adresse'                  => old('adresse', $editErrorClient?->adresse ?? ''),
        'piece_identite'           => old('piece_identite', $editErrorClient?->piece_identite ?? ''),
    ];
@endphp

<div x-data="clientsPage">
    {{-- Message d'action (succès / erreur) : hors de la zone remplacée --}}
    <div data-clients-retour class="maelya-retour" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

    {{-- Zone remplacée par le fragment serveur après chaque mutation --}}
    <div data-clients-zone class="space-y-5">
        @include('dashboard.clients._contenu')
    </div>

    {{-- ═══ MODAL CRÉATION ═══ --}}
    <div x-show="createOpen" x-cloak class="modal-backdrop" @keydown.escape.window="fermerCreation()" @click.self="fermerCreation()">
        <div class="modal max-w-lg" x-transition @click.stop>
            <div class="modal-header">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-lg flex items-center justify-center" style="background: linear-gradient(135deg, rgba(147,51,234,0.1), rgba(236,72,153,0.1));">
                        <svg class="w-4 h-4 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/>
                        </svg>
                    </div>
                    <h3 class="modal-title">Nouveau client</h3>
                </div>
                <button type="button" @click="fermerCreation()" class="btn-icon" aria-label="Fermer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="modal-body">
                {{-- Erreurs serveur après saisie sans JavaScript (repli) --}}
                @if($errors->any() && old('_form') === 'create')
                <div class="mb-4 p-3 bg-red-50 rounded-xl text-sm text-red-600 space-y-0.5">
                    @foreach($errors->all() as $e)<p>• {{ $e }}</p>@endforeach
                </div>
                @endif
                <div x-show="creationErreurGlobale" class="mb-4 p-3 bg-red-50 dark:bg-red-500/10 rounded-xl text-sm text-red-600 dark:text-red-300" role="alert">
                    <span x-text="creationErreurGlobale"></span>
                </div>
                <form x-ref="formulaireCreation" method="POST" action="{{ route('dashboard.clients.store') }}" data-ajax
                      @submit.prevent="soumettreCreation()" class="space-y-4">
                    @csrf
                    <input type="hidden" name="_form" value="create">

                    {{-- Type de client --}}
                    <div class="form-group mb-0">
                        <label class="form-label">Type de client *</label>
                        <div class="grid grid-cols-2 gap-2">
                            <label class="flex items-center gap-2 px-3 py-2 border rounded-lg cursor-pointer transition"
                                   :class="creation.type_client === 'personne_physique' ? 'border-primary-500 bg-primary-50' : 'border-gray-200 hover:border-gray-300'">
                                {{-- `checked` : valeur par défaut du groupe, rétablie par form.reset() à chaque ouverture --}}
                                <input type="radio" name="type_client" value="personne_physique" class="text-primary-600"
                                       x-model="creation.type_client" checked>
                                <span class="text-sm font-medium">👤 Personne physique</span>
                            </label>
                            <label class="flex items-center gap-2 px-3 py-2 border rounded-lg cursor-pointer transition"
                                   :class="creation.type_client === 'entreprise' ? 'border-primary-500 bg-primary-50' : 'border-gray-200 hover:border-gray-300'">
                                <input type="radio" name="type_client" value="entreprise" class="text-primary-600"
                                       x-model="creation.type_client">
                                <span class="text-sm font-medium">🏢 Entreprise</span>
                            </label>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        {{-- Champs pour personne physique --}}
                        <template x-if="creation.type_client === 'personne_physique'">
                            <div class="col-span-2 space-y-3">
                                <div class="grid grid-cols-2 gap-3">
                                    <div class="form-group mb-0">
                                        <label class="form-label">Prénom *</label>
                                        <input type="text" name="prenom" maxlength="50" class="form-input"
                                               value="{{ old('_form') === 'create' ? old('prenom') : '' }}" placeholder="Fatou"
                                               :class="creationErreurs.prenom ? 'border-red-400' : ''"
                                               :required="creation.type_client === 'personne_physique'">
                                        <p x-show="creationErreurs.prenom" x-text="creationErreurs.prenom?.[0]" class="form-error"></p>
                                    </div>
                                    <div class="form-group mb-0">
                                        <label class="form-label">Nom *</label>
                                        <input type="text" name="nom" maxlength="50" class="form-input"
                                               value="{{ old('_form') === 'create' ? old('nom') : '' }}" placeholder="Traoré"
                                               :class="creationErreurs.nom ? 'border-red-400' : ''"
                                               :required="creation.type_client === 'personne_physique'">
                                        <p x-show="creationErreurs.nom" x-text="creationErreurs.nom?.[0]" class="form-error"></p>
                                    </div>
                                </div>
                                <div class="form-group mb-0">
                                    <label class="flex items-center gap-2">
                                        <input type="checkbox" name="est_patient" value="1" class="rounded text-primary-600"
                                               {{ old('_form') === 'create' && old('est_patient') ? 'checked' : '' }}>
                                        <span class="text-sm font-medium text-gray-700">Ce client est un patient</span>
                                    </label>
                                    <p class="text-xs text-gray-500 mt-1">Affichera "Patient" sur les factures</p>
                                </div>
                                <div class="form-group mb-0">
                                    <label class="form-label">Anniversaire (jour et mois)</label>
                                    <x-input-naissance :valeur="old('_form') === 'create' ? old('date_naissance') : null" />
                                </div>
                            </div>
                        </template>

                        {{-- Champs pour entreprise --}}
                        <template x-if="creation.type_client === 'entreprise'">
                            <div class="col-span-2 space-y-3">
                                <div class="form-group mb-0">
                                    <label class="form-label">Raison sociale *</label>
                                    <input type="text" name="raison_sociale" maxlength="255" class="form-input"
                                           value="{{ old('_form') === 'create' ? old('raison_sociale') : '' }}"
                                           :class="creationErreurs.raison_sociale ? 'border-red-400' : ''"
                                           placeholder="Entreprise SARL"
                                           :required="creation.type_client === 'entreprise'">
                                    <p x-show="creationErreurs.raison_sociale" x-text="creationErreurs.raison_sociale?.[0]" class="form-error"></p>
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div class="form-group mb-0">
                                        <label class="form-label">N° Registre Commerce</label>
                                        <input type="text" name="numero_registre_commerce" maxlength="100" class="form-input"
                                               value="{{ old('_form') === 'create' ? old('numero_registre_commerce') : '' }}"
                                               placeholder="RC-123456">
                                    </div>
                                    <div class="form-group mb-0">
                                        <label class="form-label">Contact (Prénom Nom)</label>
                                        <input type="text" name="prenom" maxlength="100" class="form-input"
                                               value="{{ old('_form') === 'create' ? old('prenom') : '' }}"
                                               placeholder="Jean Dupont">
                                    </div>
                                </div>
                                <div class="form-group mb-0">
                                    <label class="form-label">Adresse entreprise</label>
                                    <textarea name="adresse_entreprise" rows="2" maxlength="500" class="form-input resize-none"
                                              placeholder="Adresse complète de l'entreprise...">{{ old('_form') === 'create' ? old('adresse_entreprise') : '' }}</textarea>
                                </div>
                            </div>
                        </template>

                        {{-- Champs communs --}}
                        <div class="form-group mb-0">
                            <label class="form-label">Téléphone *</label>
                            <input type="text" name="telephone" required maxlength="30" class="form-input"
                                   value="{{ old('_form') === 'create' ? old('telephone') : '' }}" placeholder="+225 07 00 00 00"
                                   :class="creationErreurs.telephone ? 'border-red-400' : ''">
                            <p x-show="creationErreurs.telephone" x-text="creationErreurs.telephone?.[0]" class="form-error"></p>
                        </div>
                        <div class="form-group mb-0">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" maxlength="255" class="form-input"
                                   value="{{ old('_form') === 'create' ? old('email') : '' }}" placeholder="contact@exemple.ci"
                                   :class="creationErreurs.email ? 'border-red-400' : ''">
                            <p x-show="creationErreurs.email" x-text="creationErreurs.email?.[0]" class="form-error"></p>
                        </div>

                        <div class="col-span-2 form-group mb-0">
                            <label class="form-label">Notes</label>
                            <textarea name="notes" rows="3" class="form-input resize-none"
                                      placeholder="Informations complémentaires, allergies, préférences...">{{ old('_form') === 'create' ? old('notes') : '' }}</textarea>
                            <p class="text-xs text-gray-500 mt-1">Vous pouvez utiliser le HTML basique (gras, italique, listes...)</p>
                        </div>

                        {{-- Informations supplémentaires (collapsible) - uniquement pour personne physique --}}
                        <template x-if="creation.type_client === 'personne_physique'">
                            <div class="col-span-2" x-data="{ showExtra: false }">
                                <button type="button" @click="showExtra = !showExtra"
                                        class="flex items-center gap-2 text-xs font-medium text-gray-500 hover:text-gray-700 transition-colors">
                                    <svg class="w-3.5 h-3.5 transition-transform" :class="showExtra ? 'rotate-90' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                                    </svg>
                                    Informations supplémentaires
                                </button>
                                <div x-show="showExtra" x-collapse class="mt-3 space-y-3">
                                    <div class="form-group mb-0">
                                        <label class="form-label">Adresse</label>
                                        <input type="text" name="adresse" maxlength="255" class="form-input"
                                               value="{{ old('_form') === 'create' ? old('adresse') : '' }}" placeholder="Abidjan, Cocody...">
                                    </div>
                                    <div class="form-group mb-0">
                                        <label class="form-label">Pièce d'identité</label>
                                        <input type="text" name="piece_identite" maxlength="100" class="form-input"
                                               value="{{ old('_form') === 'create' ? old('piece_identite') : '' }}" placeholder="N° CNI, Passeport...">
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                    <div class="flex gap-3 pt-1">
                        <button type="button" @click="fermerCreation()" :disabled="creationEnCours" class="btn btn-outline flex-1 justify-center">Annuler</button>
                        <button type="submit" :disabled="creationEnCours" class="btn-primary flex-1 justify-center disabled:opacity-60 disabled:cursor-wait">
                            <span x-show="creationEnCours" class="spinner spinner-sm" aria-hidden="true"></span>
                            <span x-text="creationEnCours ? 'Enregistrement…' : 'Enregistrer'"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- ═══ MODAL ÉDITION ═══ --}}
    <div x-show="editOpen" x-cloak class="modal-backdrop" @keydown.escape.window="fermerEdition()" @click.self="fermerEdition()">
        <div class="modal max-w-lg" x-transition @click.stop>
            <div class="modal-header">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-lg flex items-center justify-center" style="background: linear-gradient(135deg, rgba(147,51,234,0.1), rgba(236,72,153,0.1));">
                        <svg class="w-4 h-4 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                        </svg>
                    </div>
                    <h3 class="modal-title">Modifier le client</h3>
                </div>
                <button type="button" @click="fermerEdition()" class="btn-icon" aria-label="Fermer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="modal-body">
                {{-- Erreurs serveur après saisie sans JavaScript (repli) --}}
                @if($errors->any() && old('_form') === 'edit')
                <div class="mb-4 p-3 bg-red-50 rounded-xl text-sm text-red-600 space-y-0.5">
                    @foreach($errors->all() as $e)<p>• {{ $e }}</p>@endforeach
                </div>
                @endif
                <div x-show="editionErreurGlobale" class="mb-4 p-3 bg-red-50 dark:bg-red-500/10 rounded-xl text-sm text-red-600 dark:text-red-300" role="alert">
                    <span x-text="editionErreurGlobale"></span>
                </div>
                <form x-ref="formulaireEdition" method="POST" :action="edit.action" data-ajax
                      @submit.prevent="soumettreEdition()" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="_form" value="edit">
                    <input type="hidden" name="_client_id" :value="edit.id">

                    {{-- Type de client --}}
                    <div class="form-group mb-0">
                        <label class="form-label">Type de client *</label>
                        <div class="grid grid-cols-2 gap-2">
                            <label class="flex items-center gap-2 px-3 py-2 border rounded-lg cursor-pointer transition"
                                   :class="edit.type_client === 'personne_physique' ? 'border-primary-500 bg-primary-50' : 'border-gray-200 hover:border-gray-300'">
                                <input type="radio" name="type_client" value="personne_physique" class="text-primary-600"
                                       x-model="edit.type_client">
                                <span class="text-sm font-medium">👤 Personne physique</span>
                            </label>
                            <label class="flex items-center gap-2 px-3 py-2 border rounded-lg cursor-pointer transition"
                                   :class="edit.type_client === 'entreprise' ? 'border-primary-500 bg-primary-50' : 'border-gray-200 hover:border-gray-300'">
                                <input type="radio" name="type_client" value="entreprise" class="text-primary-600"
                                       x-model="edit.type_client">
                                <span class="text-sm font-medium">🏢 Entreprise</span>
                            </label>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        {{-- Champs pour personne physique --}}
                        <template x-if="edit.type_client === 'personne_physique'">
                            <div class="col-span-2 space-y-3">
                                <div class="grid grid-cols-2 gap-3">
                                    <div class="form-group mb-0">
                                        <label class="form-label">Prénom *</label>
                                        <input type="text" name="prenom" maxlength="50" class="form-input"
                                               x-model="edit.prenom" placeholder="Fatou"
                                               :class="editionErreurs.prenom ? 'border-red-400' : ''"
                                               :required="edit.type_client === 'personne_physique'">
                                        <p x-show="editionErreurs.prenom" x-text="editionErreurs.prenom?.[0]" class="form-error"></p>
                                    </div>
                                    <div class="form-group mb-0">
                                        <label class="form-label">Nom *</label>
                                        <input type="text" name="nom" maxlength="50" class="form-input"
                                               x-model="edit.nom" placeholder="Traoré"
                                               :class="editionErreurs.nom ? 'border-red-400' : ''"
                                               :required="edit.type_client === 'personne_physique'">
                                        <p x-show="editionErreurs.nom" x-text="editionErreurs.nom?.[0]" class="form-error"></p>
                                    </div>
                                </div>
                                <div class="form-group mb-0">
                                    <label class="flex items-center gap-2">
                                        <input type="checkbox" name="est_patient" value="1" class="rounded text-primary-600"
                                               :checked="edit.est_patient">
                                        <span class="text-sm font-medium text-gray-700">Ce client est un patient</span>
                                    </label>
                                    <p class="text-xs text-gray-500 mt-1">Affichera "Patient" sur les factures</p>
                                </div>
                                <div class="form-group mb-0">
                                    <label class="form-label">Anniversaire (jour et mois)</label>
                                    <div class="grid grid-cols-2 gap-2">
                                        <select name="date_naissance_mois" class="form-input"
                                                @change="edit.date_naissance = $el.value ? $el.value + '-' + ($refs.joureditsel?.value||'01') : ''">
                                            <option value="">Mois</option>
                                            @foreach(['01'=>'Janvier','02'=>'Février','03'=>'Mars','04'=>'Avril','05'=>'Mai','06'=>'Juin','07'=>'Juillet','08'=>'Août','09'=>'Septembre','10'=>'Octobre','11'=>'Novembre','12'=>'Décembre'] as $n=>$m)
                                            <option value="{{ $n }}" :selected="edit.date_naissance && edit.date_naissance.substring(0,2) === '{{ $n }}'">{{ $m }}</option>
                                            @endforeach
                                        </select>
                                        <select name="date_naissance_jour" x-ref="joureditsel" class="form-input"
                                                @change="edit.date_naissance = ($refs.moissel?.value||edit.date_naissance.substring(0,2)||'01') + '-' + $el.value">
                                            <option value="">Jour</option>
                                            @for($d=1;$d<=31;$d++)
                                            @php $ds=str_pad($d,2,'0',STR_PAD_LEFT) @endphp
                                            <option value="{{ $ds }}" :selected="edit.date_naissance && edit.date_naissance.substring(3,5) === '{{ $ds }}'">{{ $d }}</option>
                                            @endfor
                                        </select>
                                    </div>
                                    <input type="hidden" name="date_naissance" :value="edit.date_naissance">
                                </div>
                            </div>
                        </template>

                        {{-- Champs pour entreprise --}}
                        <template x-if="edit.type_client === 'entreprise'">
                            <div class="col-span-2 space-y-3">
                                <div class="form-group mb-0">
                                    <label class="form-label">Raison sociale *</label>
                                    <input type="text" name="raison_sociale" maxlength="255" class="form-input"
                                           x-model="edit.raison_sociale" placeholder="Entreprise SARL"
                                           :class="editionErreurs.raison_sociale ? 'border-red-400' : ''"
                                           :required="edit.type_client === 'entreprise'">
                                    <p x-show="editionErreurs.raison_sociale" x-text="editionErreurs.raison_sociale?.[0]" class="form-error"></p>
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div class="form-group mb-0">
                                        <label class="form-label">N° Registre Commerce</label>
                                        <input type="text" name="numero_registre_commerce" maxlength="100" class="form-input"
                                               x-model="edit.numero_registre_commerce" placeholder="RC-123456">
                                    </div>
                                    <div class="form-group mb-0">
                                        <label class="form-label">Contact (Prénom Nom)</label>
                                        <input type="text" name="prenom" maxlength="100" class="form-input"
                                               x-model="edit.prenom" placeholder="Jean Dupont">
                                    </div>
                                </div>
                                <div class="form-group mb-0">
                                    <label class="form-label">Adresse entreprise</label>
                                    <textarea name="adresse_entreprise" rows="2" maxlength="500" class="form-input resize-none"
                                              x-model="edit.adresse_entreprise"
                                              placeholder="Adresse complète de l'entreprise..."></textarea>
                                </div>
                            </div>
                        </template>

                        {{-- Champs communs --}}
                        <div class="form-group mb-0">
                            <label class="form-label">Téléphone *</label>
                            <input type="text" name="telephone" required maxlength="30" class="form-input"
                                   x-model="edit.telephone" placeholder="+225 07 00 00 00"
                                   :class="editionErreurs.telephone ? 'border-red-400' : ''">
                            <p x-show="editionErreurs.telephone" x-text="editionErreurs.telephone?.[0]" class="form-error"></p>
                        </div>
                        <div class="form-group mb-0">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" maxlength="255" class="form-input"
                                   x-model="edit.email" placeholder="contact@exemple.ci"
                                   :class="editionErreurs.email ? 'border-red-400' : ''">
                            <p x-show="editionErreurs.email" x-text="editionErreurs.email?.[0]" class="form-error"></p>
                        </div>

                        <div class="col-span-2 form-group mb-0">
                            <label class="form-label">Notes</label>
                            <textarea name="notes" rows="3" class="form-input resize-none"
                                      x-model="edit.notes"
                                      placeholder="Informations complémentaires, allergies, préférences..."></textarea>
                            <p class="text-xs text-gray-500 mt-1">Vous pouvez utiliser le HTML basique (gras, italique, listes...)</p>
                        </div>

                        {{-- Informations supplémentaires (collapsible) - uniquement pour personne physique --}}
                        <template x-if="edit.type_client === 'personne_physique'">
                            <div class="col-span-2" x-data="{ showExtraEdit: false }">
                                <button type="button" @click="showExtraEdit = !showExtraEdit"
                                        class="flex items-center gap-2 text-xs font-medium text-gray-500 hover:text-gray-700 transition-colors">
                                    <svg class="w-3.5 h-3.5 transition-transform" :class="showExtraEdit ? 'rotate-90' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                                    </svg>
                                    Informations supplémentaires
                                </button>
                                <div x-show="showExtraEdit" x-collapse class="mt-3 space-y-3">
                                    <div class="form-group mb-0">
                                        <label class="form-label">Adresse</label>
                                        <input type="text" name="adresse" maxlength="255" class="form-input"
                                               x-model="edit.adresse" placeholder="Abidjan, Cocody...">
                                    </div>
                                    <div class="form-group mb-0">
                                        <label class="form-label">Pièce d'identité</label>
                                        <input type="text" name="piece_identite" maxlength="100" class="form-input"
                                               x-model="edit.piece_identite" placeholder="N° CNI, Passeport...">
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                    <div class="flex gap-3 pt-1">
                        <button type="button" @click="fermerEdition()" :disabled="editionEnCours" class="btn btn-outline flex-1 justify-center">Annuler</button>
                        <button type="submit" :disabled="editionEnCours" class="btn-primary flex-1 justify-center disabled:opacity-60 disabled:cursor-wait">
                            <span x-show="editionEnCours" class="spinner spinner-sm" aria-hidden="true"></span>
                            <span x-text="editionEnCours ? 'Enregistrement…' : 'Enregistrer'"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('clientsPage', () => ({
                onglet: '{{ request('onglet', request()->hasAny(['statut_avis']) ? 'avis' : 'clients') }}',
                createOpen: {{ ($errors->any() && old('_form') === 'create') ? 'true' : 'false' }},
                editOpen: {{ $editErrorClient ? 'true' : 'false' }},
                viewMode: 'table',

                // ── Modale de création ────────────────────────────────────
                creation: { type_client: @js(old('type_client', 'personne_physique')) },
                creationErreurs: {},
                creationErreurGlobale: '',
                creationEnCours: false,

                // ── Modale d'édition ──────────────────────────────────────
                edit: @js($etatEdition),
                editionErreurs: {},
                editionErreurGlobale: '',
                editionEnCours: false,

                // ── Actions unitaires de la liste (archiver, supprimer, avis)
                actionEnCours: false,
                zone: null,
                retour: null,

                init() {
                    this.zone = this.$el.querySelector('[data-clients-zone]');
                    this.retour = this.$el.querySelector('[data-clients-retour]');

                    this.$el.addEventListener('submit', (e) => {
                        const form = e.target;

                        if (!(form instanceof HTMLFormElement) || ! form.hasAttribute('data-ajax')) return;
                        if (! this.zone || ! this.zone.contains(form)) return;

                        e.preventDefault();
                        this.envoyerAction(form);
                    });
                },

                // ── Création ──────────────────────────────────────────────
                ouvrirCreation() {
                    this.creation = { type_client: 'personne_physique' };
                    this.creationErreurs = {};
                    this.creationErreurGlobale = '';
                    this.createOpen = true;

                    // Le formulaire est réutilisé d'une ouverture à l'autre :
                    // on repart de ses valeurs par défaut.
                    this.$nextTick(() => this.$refs.formulaireCreation?.reset());
                },

                fermerCreation() {
                    if (this.creationEnCours) return;
                    this.createOpen = false;
                },

                async soumettreCreation() {
                    if (this.creationEnCours) return;

                    this.creationEnCours = true;
                    this.creationErreurs = {};
                    this.creationErreurGlobale = '';

                    const resultat = await window.maelyaAjax.envoyer('{{ route('dashboard.clients.store') }}', {
                        body: new FormData(this.$refs.formulaireCreation),
                    });

                    if (resultat.ok) {
                        this.appliquer(resultat);
                        this.createOpen = false;
                        window.maelyaAjax.message(this.retour, resultat.message);
                    } else if (resultat.status === 422 && resultat.data.errors) {
                        this.creationErreurs = resultat.data.errors;
                        this.creationErreurGlobale = Object.values(resultat.data.errors).flat().join(' ');
                    } else {
                        this.creationErreurGlobale = resultat.message;
                    }

                    this.creationEnCours = false;
                },

                // ── Édition ───────────────────────────────────────────────
                openEdit(client) {
                    this.edit = client;
                    this.editionErreurs = {};
                    this.editionErreurGlobale = '';
                    this.editOpen = true;
                },

                fermerEdition() {
                    if (this.editionEnCours) return;
                    this.editOpen = false;
                },

                async soumettreEdition() {
                    if (this.editionEnCours || ! this.edit.action) return;

                    this.editionEnCours = true;
                    this.editionErreurs = {};
                    this.editionErreurGlobale = '';

                    const resultat = await window.maelyaAjax.envoyer(this.edit.action, {
                        body: new FormData(this.$refs.formulaireEdition),
                    });

                    if (resultat.ok) {
                        this.appliquer(resultat);
                        this.editOpen = false;
                        window.maelyaAjax.message(this.retour, resultat.message);
                    } else if (resultat.status === 422 && resultat.data.errors) {
                        this.editionErreurs = resultat.data.errors;
                        this.editionErreurGlobale = Object.values(resultat.data.errors).flat().join(' ');
                    } else {
                        this.editionErreurGlobale = resultat.message;
                    }

                    this.editionEnCours = false;
                },

                // ── Actions unitaires de la liste ─────────────────────────
                async envoyerAction(form) {
                    if (this.actionEnCours) return;
                    this.actionEnCours = true;

                    const bouton = form.querySelector('button');
                    if (bouton) bouton.disabled = true;

                    // Les actions « avis » renvoient le fragment de cette page
                    // uniquement quand on vient d'ici (page Avis autonome ailleurs).
                    let url = form.action;
                    if (form.dataset.fragment) {
                        const cible = new URL(url, window.location.origin);
                        cible.searchParams.set('fragment', form.dataset.fragment);
                        url = cible.href;
                    }

                    const resultat = await window.maelyaAjax.envoyer(url, { body: new FormData(form) });

                    if (resultat.ok) {
                        this.appliquer(resultat);
                        window.maelyaAjax.message(this.retour, resultat.message);
                    } else {
                        if (bouton) bouton.disabled = false;
                        window.maelyaAjax.message(this.retour, resultat.message, 'error');
                    }

                    this.actionEnCours = false;
                },

                /** Remplace la liste par le fragment serveur et met en évidence la ligne touchée. */
                appliquer(resultat) {
                    if (resultat.data.html && this.zone) {
                        this.zone.innerHTML = resultat.data.html;
                        window.maelyaAjax.surligner(this.zone, resultat.data.cible);
                    }
                },
            }));
        });
    </script>
    @endpush
</div>
</x-dashboard-layout>
