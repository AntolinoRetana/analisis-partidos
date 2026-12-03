<?php

use App\Models\Team;
use App\Models\TeamAlias;

it('une a su equipo del CSV los nombres de la lista y respeta lo corregido a mano', function () {
    config(['equipos.equivalencias' => ['Leverkusen' => ['Bayer Leverkusen']]]);
    $csv = Team::create(['name' => 'Leverkusen', 'csv_name' => 'Leverkusen', 'country' => 'Germany']);
    $otro = Team::create(['name' => 'Bayer Leverkusen']);
    $manual = Team::create(['name' => 'Elegido a mano']);
    TeamAlias::create(['source' => 'api_football', 'external_id' => '168', 'name' => 'Bayer Leverkusen', 'team_id' => $otro->id, 'status' => 'nuevo']);
    TeamAlias::create(['source' => 'football_data_org', 'external_id' => '3', 'name' => 'Bayer Leverkusen', 'team_id' => $manual->id, 'status' => 'manual']);

    $this->artisan('equipos:equivalencias')->expectsOutputToContain('Nombres unidos: 1')->assertSuccessful();

    expect(TeamAlias::where('external_id', '168')->value('team_id'))->toBe($csv->id)
        ->and($csv->fresh()->api_football_id)->toBe(168)
        ->and(TeamAlias::where('external_id', '3')->value('team_id'))->toBe($manual->id)
        // El equipo que quedó vacío se borra
        ->and(Team::find($otro->id))->toBeNull();
});

it('no une un equipo de otro país con el mismo nombre', function () {
    config(['equipos.equivalencias' => ['Ath Bilbao' => ['Athletic Club']]]);
    $bilbao = Team::create(['name' => 'Ath Bilbao', 'csv_name' => 'Ath Bilbao', 'country' => 'Spain']);
    $brasil = Team::create(['name' => 'Athletic Club', 'country' => 'Brazil']);
    $sinPais = Team::create(['name' => 'Athletic Club']);
    TeamAlias::create(['source' => 'api_football', 'external_id' => '13975', 'name' => 'Athletic Club', 'team_id' => $brasil->id, 'status' => 'nuevo']);
    TeamAlias::create(['source' => 'api_football', 'external_id' => '531', 'name' => 'Athletic Club', 'team_id' => $sinPais->id, 'status' => 'nuevo']);

    $this->artisan('equipos:equivalencias')->expectsOutputToContain('Nombres unidos: 1')->assertSuccessful();

    expect(TeamAlias::where('external_id', '13975')->value('team_id'))->toBe($brasil->id)
        ->and(TeamAlias::where('external_id', '531')->value('team_id'))->toBe($bilbao->id);
});
