@if (session('status'))
    <div class="flash flash--ok" role="status">{{ session('status') }}</div>
@endif
@if (session('error'))
    <div class="flash flash--error" role="alert">{{ session('error') }}</div>
@endif
@if ($errors->any() && ! ($hideErrorSummary ?? false))
    <div class="flash flash--error" role="alert">
        <div>
            @if ($errors->count() === 1)
                {{ $errors->first() }}
            @else
                Controleer de gemarkeerde velden:
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
@endif
