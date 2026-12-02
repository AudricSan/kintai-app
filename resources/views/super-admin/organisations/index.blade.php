@component('layouts.super-admin', ['titre' => __('super.organizations_title')])
    <h1>{{ __('super.organizations_title') }}</h1>

    @if ($creee !== null)
        <p role="status">{{ $creee }}</p>
    @endif

    <div class="toolbar">
        <a class="button" href="{{ route('super.organisations.create') }}">{{ __('super.create_button') }}</a>
    </div>

    @if ($organisations->isEmpty())
        <p>{{ __('super.none') }}</p>
    @else
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">{{ __('super.name') }}</th>
                    <th scope="col">{{ __('super.slug') }}</th>
                    <th scope="col">{{ __('super.domain') }}</th>
                    <th scope="col">{{ __('super.status') }}</th>
                    <th scope="col">{{ __('ui.actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($organisations as $organisation)
                    <tr>
                        <th scope="row">{{ $organisation->nom }}</th>
                        <td>{{ $organisation->slug }}</td>
                        <td>{{ $organisation->domaine }}</td>
                        <td><span class="badge @if (! $organisation->isActive()) badge--refusee @endif">{{ __('super.status_'.$organisation->statut) }}</span></td>
                        <td>
                            @if ($organisation->isActive())
                                <a href="{{ route('super.organisations.suspend', $organisation->getTenantKey()) }}">{{ __('super.suspend') }}</a>
                            @else
                                <form method="post" action="{{ route('super.organisations.reactivate', $organisation->getTenantKey()) }}">
                                    @csrf
                                    <button class="button" type="submit">{{ __('super.reactivate') }}</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endcomponent
