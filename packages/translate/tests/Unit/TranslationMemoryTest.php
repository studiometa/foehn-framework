<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Format;
use Studiometa\Foehn\Translate\Memory\TranslationMemory;

beforeEach(function () {
    $this->directory = translateTempDirectory();
    $this->memory = new TranslationMemory($this->directory . '/foehn-translate');
});

afterEach(function () {
    translateRemoveDirectory($this->directory);
});

it('has no translation at first', function () {
    expect($this->memory->get('en', 'fr', Format::Text, 'Hello'))->toBeNull();
    expect($this->memory->getMany('en', 'fr', Format::Text, ['Hello']))->toBe([]);
});

it('keeps the translation of a source text that has only digits', function () {
    $this->memory->put('en', 'fr', Format::Text, '2024', 'deux mille vingt-quatre', 'fake', '1');
    $this->memory->putMany('en', 'fr', Format::Text, ['10' => 'dix', 'Hello' => 'Bonjour'], 'fake', '1');

    $memory = new TranslationMemory($this->directory . '/foehn-translate');

    expect($memory->getMany('en', 'fr', Format::Text, ['2024', '10', 'Hello']))->toBe([
        2024 => 'deux mille vingt-quatre',
        10 => 'dix',
        'Hello' => 'Bonjour',
    ]);
    expect($memory->get('en', 'fr', Format::Text, '2024'))->toBe('deux mille vingt-quatre');
    expect($memory->getEntries('en', 'fr', Format::Text, ['10']))->toBe([10 => ['dix', 'fake']]);
});

it('keeps translations in one file for each pair, keyed by the hash of the format and the source', function () {
    $this->memory->put('en', 'fr', Format::Text, 'Hello', 'Bonjour', 'fake', '1');

    $file = $this->directory . '/foehn-translate/memory-en-fr.php';
    $data = include $file;
    $key = sha1("text\0Hello");

    expect(array_keys($data))->toBe([$key]);
    expect($data[$key][0])->toBe('Bonjour');
    expect($data[$key][1])->toBe('fake');
    expect($data[$key][2])->toBe('1');
    expect($data[$key][3])->toMatch('/^\d{4}-\d{2}-\d{2}T/');
    expect(file_get_contents($file))->toStartWith("<?php\nreturn [");
});

it('reads what a new instance finds in the files', function () {
    $this->memory->putMany('en', 'fr', Format::Text, ['Hello' => 'Bonjour', 'Bye' => 'Au revoir'], 'fake', '1');
    $other = new TranslationMemory($this->directory . '/foehn-translate');

    expect($other->getMany('en', 'fr', Format::Text, ['Hello', 'Missing', 'Bye']))->toBe([
        'Hello' => 'Bonjour',
        'Bye' => 'Au revoir',
    ]);
    expect($other->get('en', 'fr', Format::Text, 'Bye'))->toBe('Au revoir');
});

it('keeps the format and the pair apart', function () {
    $this->memory->put('en', 'fr', Format::Text, 'Hello', 'Bonjour', 'fake', '1');

    expect($this->memory->get('en', 'fr', Format::Html, 'Hello'))->toBeNull();
    expect($this->memory->get('en', 'de', Format::Text, 'Hello'))->toBeNull();
});

it('merges with what another process wrote since the last read', function () {
    $other = new TranslationMemory($this->directory . '/foehn-translate');

    $this->memory->put('en', 'fr', Format::Text, 'One', 'Un', 'fake', '1');
    $other->put('en', 'fr', Format::Text, 'Two', 'Deux', 'fake', '1');
    $this->memory->put('en', 'fr', Format::Text, 'Three', 'Trois', 'fake', '1');

    $fresh = new TranslationMemory($this->directory . '/foehn-translate');

    expect($fresh->getMany('en', 'fr', Format::Text, ['One', 'Two', 'Three']))->toBe([
        'One' => 'Un',
        'Two' => 'Deux',
        'Three' => 'Trois',
    ]);
});

it('replaces a translation and leaves no temporary file', function () {
    $this->memory->put('en', 'fr', Format::Text, 'Hello', 'Salut', 'fake', '1');
    $this->memory->put('en', 'fr', Format::Text, 'Hello', 'Bonjour', 'fake', '2');

    expect($this->memory->get('en', 'fr', Format::Text, 'Hello'))->toBe('Bonjour');
    expect(glob($this->directory . '/foehn-translate/*.tmp'))->toBe([]);
});

it('writes a source text with quotes and backslashes back as it was', function () {
    $source = "It's a \"test\" with a \\ and \$x and a\nnew line";
    $this->memory->put('en', 'fr', Format::Text, $source, "C'est un « test »\n", 'fake', '1');

    expect((new TranslationMemory($this->directory . '/foehn-translate'))->get('en', 'fr', Format::Text, $source))
        ->toBe("C'est un « test »\n");
});

describe('human entries', function () {
    it('never lets a machine driver replace an entry of a person', function () {
        $this->memory->put('en', 'de', Format::Text, 'Commission', 'Auftragsarbeit', TranslationMemory::HUMAN, '');
        $this->memory->putMany('en', 'de', Format::Text, ['Commission' => 'Provision', 'Other' => 'Anderes'], 'fake', '1');

        $entries = $this->memory->getEntries('en', 'de', Format::Text, ['Commission', 'Other']);

        expect($entries)->toBe(['Commission' => ['Auftragsarbeit', 'human'], 'Other' => ['Anderes', 'fake']]);
        expect($this->memory->getMany('en', 'de', Format::Text, ['Commission']))->toBe(['Commission' => 'Auftragsarbeit']);
        expect($this->memory->get('en', 'de', Format::Text, 'Commission'))->toBe('Auftragsarbeit');
    });

    it('keeps the protection for a new instance, that reads the file', function () {
        $this->memory->put('en', 'de', Format::Text, 'Hello', 'Guten Tag', TranslationMemory::HUMAN, '');
        $other = new TranslationMemory($this->directory . '/foehn-translate');
        $other->put('en', 'de', Format::Text, 'Hello', 'Hallo', 'fake', '1');

        expect($this->memory->get('en', 'de', Format::Text, 'Hello'))->toBe('Guten Tag');
        expect(new TranslationMemory($this->directory . '/foehn-translate')->get('en', 'de', Format::Text, 'Hello'))->toBe('Guten Tag');
    });

    it('lets a person replace an entry of a machine, and another entry of a person', function () {
        $this->memory->put('en', 'de', Format::Text, 'Hello', 'Hallo', 'fake', '1');
        $this->memory->put('en', 'de', Format::Text, 'Hello', 'Guten Tag', TranslationMemory::HUMAN, '');
        $this->memory->put('en', 'de', Format::Text, 'Hello', 'Servus', TranslationMemory::HUMAN, '');

        expect($this->memory->get('en', 'de', Format::Text, 'Hello'))->toBe('Servus');
    });

    it('reads the entries of the old format, that have no driver, as machine entries', function () {
        $path = $this->directory . '/foehn-translate/memory-en-de.php';
        mkdir(dirname($path), 0o777, true);
        file_put_contents($path, "<?php\nreturn " . var_export([
            TranslationMemory::key(Format::Text, 'Old') => ['Alt'],
            TranslationMemory::key(Format::Text, 'Broken') => 'not an entry',
        ], true) . ";\n");

        expect($this->memory->getEntries('en', 'de', Format::Text, ['Old', 'Broken']))->toBe(['Old' => ['Alt', '']]);

        $this->memory->put('en', 'de', Format::Text, 'Old', 'Veraltet', 'fake', '1');

        expect($this->memory->get('en', 'de', Format::Text, 'Old'))->toBe('Veraltet');
    });
});
