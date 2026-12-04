<div>
    <h1>{{ __('settings.title') }}</h1>
    <p>{{ __('settings.intro') }}</p>

    <nav class="onglets" aria-label="{{ __('settings.tabs_label') }}">
        @foreach (\App\Livewire\Admin\Reglages::ONGLETS as $cle)
            <a href="{{ route('admin.settings', ['onglet' => $cle]) }}" @if ($onglet === $cle) aria-current="page" @endif>{{ __('settings.tab_'.$cle) }}</a>
        @endforeach
    </nav>

    @if ($message !== '')
        <p role="{{ $erreur ? 'alert' : 'status' }}">{{ $message }}</p>
    @endif

    @if ($onglet === 'identite')
        <section aria-labelledby="reglages-identite">
            <h2 id="reglages-identite">{{ __('settings.tab_identite') }}</h2>
            <form wire:submit="enregistrerIdentite">
                <div class="field">
                    <label for="nom">{{ __('settings.org_name') }}</label>
                    <input id="nom" type="text" wire:model="nom" maxlength="100" autocomplete="off" required>
                    @error('nom') <p role="alert">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="langue">{{ __('settings.default_language') }}</label>
                    <select id="langue" wire:model="langue">
                        @foreach ($langues as $code => $libelle)
                            <option value="{{ $code }}">{{ $libelle }}</option>
                        @endforeach
                    </select>
                    <p>{{ __('settings.default_language_help') }}</p>
                    @error('langue') <p role="alert">{{ $message }}</p> @enderror
                </div>
                <button class="button" type="submit">{{ __('ui.save') }}</button>
            </form>
        </section>
    @elseif ($onglet === 'fuseau')
        <section aria-labelledby="reglages-fuseau">
            <h2 id="reglages-fuseau">{{ __('settings.tab_fuseau') }}</h2>
            <p>{{ __('settings.timezone_help', ['fuseau' => $fuseauInstallation]) }}</p>
            <form wire:submit="enregistrerFuseau">
                <div class="field">
                    <label for="fuseau">{{ __('settings.default_timezone') }}</label>
                    <input id="fuseau" type="text" wire:model="fuseau" maxlength="64" autocomplete="off" placeholder="Europe/Paris" required>
                    @error('fuseau') <p role="alert">{{ $message }}</p> @enderror
                </div>
                <button class="button" type="submit">{{ __('ui.save') }}</button>
            </form>
        </section>
    @elseif ($onglet === 'maintenance')
        <section aria-labelledby="reglages-maintenance">
            <h2 id="reglages-maintenance">{{ __('settings.tab_maintenance') }}</h2>
            <p>{{ __('settings.maintenance_help') }}</p>
            <form wire:submit="enregistrerMaintenance">
                <div class="field">
                    <label><input type="checkbox" wire:model="maintenanceActive"> {{ __('settings.maintenance_enable') }}</label>
                </div>
                <div class="field">
                    <label for="maintenance-message">{{ __('settings.maintenance_message') }}</label>
                    <textarea id="maintenance-message" wire:model="maintenanceMessage" rows="3" maxlength="500"></textarea>
                    @error('maintenanceMessage') <p role="alert">{{ $message }}</p> @enderror
                </div>
                <button class="button" type="submit">{{ __('ui.save') }}</button>
            </form>
        </section>
    @else
        <section aria-labelledby="reglages-mail">
            <h2 id="reglages-mail">{{ __('settings.tab_mail') }}</h2>
            <form wire:submit="enregistrerMail">
                <div class="field">
                    <label for="expediteur-adresse">{{ __('settings.from_address') }}</label>
                    <input id="expediteur-adresse" type="email" wire:model="expediteurAdresse" maxlength="190" autocomplete="off">
                    <p>{{ __('settings.from_help') }}</p>
                    @error('expediteurAdresse') <p role="alert">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="expediteur-nom">{{ __('settings.from_name') }}</label>
                    <input id="expediteur-nom" type="text" wire:model="expediteurNom" maxlength="100" autocomplete="off">
                    @error('expediteurNom') <p role="alert">{{ $message }}</p> @enderror
                </div>

                @if ($smtpAutorise)
                    <fieldset class="field">
                        <legend>{{ __('settings.smtp_title') }}</legend>
                        <p>{{ __('settings.smtp_help') }}</p>
                        <label for="smtp-hote">{{ __('settings.smtp_host') }}</label>
                        <input id="smtp-hote" type="text" wire:model="smtpHote" maxlength="255" autocomplete="off">
                        @error('smtpHote') <p role="alert">{{ $message }}</p> @enderror
                        <label for="smtp-port">{{ __('settings.smtp_port') }}</label>
                        <input id="smtp-port" type="number" wire:model="smtpPort" min="1" max="65535">
                        @error('smtpPort') <p role="alert">{{ $message }}</p> @enderror
                        <label for="smtp-chiffrement">{{ __('settings.smtp_encryption') }}</label>
                        <select id="smtp-chiffrement" wire:model="smtpChiffrement">
                            <option value="tls">{{ __('settings.smtp_starttls') }}</option>
                            <option value="ssl">{{ __('settings.smtp_ssl') }}</option>
                        </select>
                        <label for="smtp-utilisateur">{{ __('settings.smtp_user') }}</label>
                        <input id="smtp-utilisateur" type="text" wire:model="smtpUtilisateur" maxlength="190" autocomplete="off">
                        <label for="smtp-mot-de-passe">{{ __('settings.smtp_password') }}</label>
                        <input id="smtp-mot-de-passe" type="password" wire:model="smtpMotDePasse" maxlength="500" autocomplete="new-password">
                        <p>{{ $aUnMotDePasse ? __('settings.smtp_password_saved') : __('settings.smtp_password_none') }}</p>
                        @if ($aUnMotDePasse)
                            <label><input type="checkbox" wire:model="smtpEffacerMotDePasse"> {{ __('settings.smtp_password_clear') }}</label>
                        @endif
                        @error('smtpMotDePasse') <p role="alert">{{ $message }}</p> @enderror
                    </fieldset>
                @else
                    <p>{{ __('settings.smtp_saas') }}</p>
                @endif

                <button class="button" type="submit">{{ __('ui.save') }}</button>
            </form>

            <h3>{{ __('settings.test_title') }}</h3>
            <p>{{ __('settings.test_help', ['adresse' => $adresseTest]) }}</p>
            <button class="button" type="button" wire:click="envoyerTest" wire:loading.attr="disabled">{{ __('settings.test_button') }}</button>
        </section>
    @endif
</div>
