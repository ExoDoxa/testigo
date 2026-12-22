<form method="post" action="{{ route('demo.store') }}" class="store">
    @csrf
    <input type="hidden" name="on" value="{{ $storeOn ? 0 : 1 }}">
    <i class="lamp {{ $storeOn ? 'delivered' : 'off' }}" aria-hidden="true"></i>
    <span>{{ __($storeOn ? 'testigo.bench.store_on' : 'testigo.bench.store_off') }}</span>
    <button>{{ __($storeOn ? 'testigo.bench.turn_off' : 'testigo.bench.turn_on') }}</button>
</form>
