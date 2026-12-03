@component('layouts.app', ['titre' => __('admin.title')])
    <h1>{{ __('admin.title') }}</h1>
    <p>{{ __('admin.intro') }}</p>

    @foreach ($groupes as $groupe)
        <section aria-labelledby="admin-{{ $groupe['cle'] }}">
            <h2 id="admin-{{ $groupe['cle'] }}">{{ __('admin.group_'.$groupe['cle']) }}</h2>

            <div class="widgets">
                @foreach ($groupe['entrees'] as $entree)
                    <div class="widget">
                        <h3><a href="{{ route($entree['route']) }}">{{ __('admin.entry_'.$entree['cle']) }}</a></h3>
                        <p>{{ __('admin.desc_'.$entree['cle']) }}</p>
                    </div>
                @endforeach
            </div>
        </section>
    @endforeach
@endcomponent
