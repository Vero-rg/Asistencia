@props(['for'])

@error($for)
    <p {{ $attributes->merge(['class' => 'text-sm font-medium text-rose-600']) }}>{{ $message }}</p>
@enderror
