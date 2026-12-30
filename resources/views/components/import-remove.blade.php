@props(['import', 'label', 'confirm'])
<form method="POST" action="{{ route('imports.destroy', $import) }}" data-confirm="{{ $confirm }}">
    @csrf
    @method('DELETE')
    <button type="submit" class="btn btn-secondary">{{ $label }}</button>
</form>
