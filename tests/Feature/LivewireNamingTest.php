<?php

use Livewire\Component;

test('no Livewire component has a public method with the same name as a public property', function () {
    $clashes = [];

    foreach (glob(app_path('Livewire/{,*/,*/*/}*.php'), GLOB_BRACE) as $file) {
        $class = 'App\\'.str_replace(['/', '.php'], ['\\', ''], substr($file, strlen(app_path()) + 1));

        if (! class_exists($class) || ! is_subclass_of($class, Component::class)) {
            continue;
        }

        $reflection = new ReflectionClass($class);
        $properties = collect($reflection->getProperties(ReflectionProperty::IS_PUBLIC))->map->getName();
        $methods = collect($reflection->getMethods(ReflectionMethod::IS_PUBLIC))->filter(fn ($m) => $m->getDeclaringClass()->getName() === $class)->map->getName();

        foreach ($properties->intersect($methods) as $name) {
            $clashes[] = "{$class}::{$name}";
        }
    }

    expect($clashes)->toBe([]);
});
