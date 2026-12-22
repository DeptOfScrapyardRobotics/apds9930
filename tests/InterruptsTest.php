<?php

use DeptOfScrapyardRobotics\Sensors\APDS9930\APDS9930InterruptEvent;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930InterruptFunction;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930LightPersistence;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Tests\Support\FakeInterruptPin;

/** The names of a list of events or mail. */
function named(array $events): array
{
    return array_map(fn (APDS9930InterruptEvent $event): string => $event->name(), $events);
}

it('reads STATUS and the results once on an unwired pin, clears what fired, and hands each handler its event', function (): void {
    [$apds, $chip] = settled();
    $seen = [];
    $apds->interrupts()->on(APDS9930InterruptFunction::LIGHT, function (APDS9930InterruptEvent $event) use (&$seen): void {
        $seen[] = $event;
    });
    $apds->watchLight(0, 200);
    $chip->land();

    $events = $apds->interrupts()->poll();

    expect($events)->toHaveCount(1)
        ->and($seen)->toBe($events)
        ->and($events[0]->name())->toBe('apds9930.light')
        ->and($events[0]->reading->light->broadband)->toBe(281)
        ->and($events[0]->reading->status->light_interrupt)->toBeTrue()
        ->and(array_slice($chip->transactions, -2))->toBe([['r 13 7'], ['f 06']])
        ->and($apds->interrupts()->poll())->toBe([]);
});

it('reads nothing from the bus while a wired pin is high, or while nothing is watched', function (?FakeInterruptPin $pin, bool $watching): void {
    [$apds, $chip] = settled($pin);
    $watching && $apds->watchProximity(0, 300);
    $chip->land();
    $before = count($chip->transactions);

    expect($apds->interrupts()->poll())->toBe([])
        ->and(count($chip->transactions))->toBe($before);
})->with([
    'wired and quiet' => [fn () => new FakeInterruptPin(22), true],
    'unwired, nothing watched' => [fn () => null, false],
]);

it('dispatches when the pin falls, stamped with the edge, and the pin rises once the interrupt is cleared', function (): void {
    [$apds, $chip] = settled($pin = new FakeInterruptPin(22));
    $apds->watchProximity(0, 30);
    $chip->land();
    $fallen = hrtime(true);

    [$event] = $apds->interrupts()->poll();

    expect($pin->level)->toBeTrue()
        ->and($event->function)->toBe(APDS9930InterruptFunction::PROXIMITY)
        ->and($event->timestamp_ns)->toBeLessThanOrEqual($fallen)
        ->and($event->reading->proximity)->toBe(42)
        ->and(array_slice($chip->transactions, -2))->toBe([['r 13 7'], ['f 05']]);
});

it('serves a pin that sits low with no edge to show for it', function (): void {
    [$apds, $chip] = settled($pin = new FakeInterruptPin(22));
    $apds->watchLight(0, 200);
    $chip->land();
    $pin->pollEdges(true, true);

    expect(named($apds->interrupts()->poll()))->toBe(['apds9930.light'])
        ->and($pin->level)->toBeTrue();
});

it('leaves an interrupt that is not watched alone: no event, and its flag not cleared', function (): void {
    [$apds, $chip] = settled();
    $apds->watchLight(0, 200);
    $chip->land();

    expect($chip->registers[0x13] & 0x30)->toBe(0x30)
        ->and(named($apds->interrupts()->poll()))->toBe(['apds9930.light'])
        ->and($chip->registers[0x13] & 0x30)->toBe(0x20);
});

it('delivers both from one read and clears them with one command', function (): void {
    [$apds, $chip] = settled($pin = new FakeInterruptPin(22));
    $apds->watchLight(0, 200);
    $apds->watchProximity(0, 30);
    $chip->land();

    expect(named($apds->interrupts()->poll()))->toBe(['apds9930.proximity', 'apds9930.light'])
        ->and(array_slice($chip->transactions, -2))->toBe([['r 13 7'], ['f 07']])
        ->and($pin->level)->toBeTrue();
});

it('reads again for one that fires after the read, which its clear leaves holding the pin low', function (): void {
    [$apds, $chip] = settled($pin = new FakeInterruptPin(22));
    $apds->watchLight(0, 200);
    $apds->watchProximity(0, 300);
    $apds->interrupts()->on(APDS9930InterruptFunction::LIGHT, function () use ($chip): void {
        $chip->counts = [100, 36, 900];
        $chip->land();
    });
    $chip->land();

    $events = $apds->interrupts()->poll();

    expect(named($events))->toBe(['apds9930.light', 'apds9930.proximity'])
        ->and($events[1]->reading->proximity)->toBe(900)
        ->and(array_slice($chip->transactions, -4))->toBe([['r 13 7'], ['f 06'], ['r 13 7'], ['f 05']])
        ->and($pin->level)->toBeTrue();
});

it('clears before the handlers run, so a handler can move the window it fired for', function (): void {
    [$apds, $chip] = settled($pin = new FakeInterruptPin(22));
    $apds->watchProximity(0, 30);
    $apds->interrupts()->on(APDS9930InterruptFunction::PROXIMITY, fn () => $apds->watchProximity(30, 0xFFFF));
    $chip->land();

    $apds->interrupts()->poll();

    expect(array_slice($chip->transactions, -3))->toBe([['r 13 7'], ['f 05'], ['w 08 1E00FFFF', 'w 0C 10', 'f 05', 'w 00 27']])
        ->and($pin->level)->toBeTrue();

    $chip->land();

    expect($pin->level)->toBeTrue();

    $chip->counts = [281, 36, 12];
    $chip->land();

    expect($pin->level)->toBeFalse();
});

it('counts the results in a row a persistence asks for', function (): void {
    [$apds, $chip] = settled($pin = new FakeInterruptPin(22));
    $apds->watchLight(0, 200, APDS9930LightPersistence::OUTSIDE_2);
    $chip->counts = [100, 36, 42];
    $chip->land();
    $chip->counts = [281, 36, 42];
    $chip->land();

    expect($pin->level)->toBeTrue();

    $chip->land();

    expect($pin->level)->toBeFalse()
        ->and($chip->registers[0x0C])->toBe(0x02);
});

it('gives up waiting on time, wired or not', function (?FakeInterruptPin $pin): void {
    [$apds] = settled($pin);
    $apds->watchLight(0, 200);
    $started = hrtime(true);

    expect($apds->interrupts()->wait(20))->toBe([])
        ->and(hrtime(true) - $started)->toBeGreaterThanOrEqual(20_000_000);
})->with([
    'in the pin\'s listen()' => fn () => new FakeInterruptPin(22),
    'polling an unwired pin' => fn () => null,
]);

it('waits no longer than an event takes', function (): void {
    [$apds, $chip] = settled();
    $apds->watchLight(0, 200);
    $chip->land();

    expect(named($apds->interrupts()->wait(5_000)))->toBe(['apds9930.light']);
});

it('mails what a wired pin wakes the loop for, with no timer', function (): void {
    $mail = [];
    $loop = testLoop($mail);
    [$apds, $chip] = settled(new FakeInterruptPin(22));
    $apds->watchProximity(0, 30);
    $apds->interrupts('door')->attach($loop);
    $loop->at(0.02, fn () => $chip->land());

    $loop->run();

    expect(named($mail))->toBe(['door.proximity'])
        ->and(samplerDue($loop))->toBeFalse();
});

it('samples a pin that cannot wake the loop, and an unwired one, on a timer', function (?FakeInterruptPin $pin): void {
    $mail = [];
    $loop = testLoop($mail);
    [$apds, $chip] = settled($pin);
    $apds->watchLight(0, 200);
    $apds->interrupts()->attach($loop, 0.005);
    $loop->at(0.02, fn () => $chip->land());

    $loop->run();

    expect(named($mail))->toBe(['apds9930.light'])
        ->and(samplerDue($loop))->toBeTrue()
        ->and($loop->registry->wakeables())->toHaveKey('apds9930');

    $apds->close();

    expect(samplerDue($loop))->toBeFalse()
        ->and($loop->registry->wakeables())->not->toHaveKey('apds9930');
})->with([
    'sampled, as on an FT232H' => fn () => new FakeInterruptPin(4, wakes_the_loop: false),
    'unwired' => fn () => null,
]);

it('serves a pin already low when it is put on the loop', function (): void {
    $mail = [];
    $loop = testLoop($mail);
    [$apds, $chip] = settled(new FakeInterruptPin(22));
    $apds->watchLight(0, 200);
    $chip->land();

    $apds->interrupts()->attach($loop);
    $loop->run();

    expect(named($mail))->toBe(['apds9930.light']);
});

it('keeps the timer only while something is watched', function (): void {
    $mail = [];
    $loop = testLoop($mail);
    [$apds] = settled();
    $apds->interrupts()->attach($loop);

    expect(samplerDue($loop))->toBeFalse();

    $apds->watchLight(0, 0xFFFF);
    $apds->watchProximity(0, 0xFFFF);

    expect(samplerDue($loop))->toBeTrue();

    $apds->unwatch(APDS9930InterruptFunction::PROXIMITY);

    expect(samplerDue($loop))->toBeTrue();

    $apds->unwatch(APDS9930InterruptFunction::LIGHT);

    expect(samplerDue($loop))->toBeFalse();

    $apds->watchLight(0, 0xFFFF);
    $apds->sleep();

    expect(samplerDue($loop))->toBeFalse();

    $apds->wake();

    expect(samplerDue($loop))->toBeTrue();
});

it('stops watching one and keeps the other', function (): void {
    [$apds, $chip] = settled();
    $apds->watchLight(0, 200);
    $apds->watchProximity(0, 30);

    $apds->unwatch(APDS9930InterruptFunction::LIGHT);

    expect($chip->last())->toBe(['w 00 27', 'f 06'])
        ->and($apds->watched())->toBe([APDS9930InterruptFunction::PROXIMITY]);

    $apds->clearInterrupts(APDS9930InterruptFunction::PROXIMITY);

    expect($chip->last())->toBe(['f 05']);
});

it('lets the pin go to sleep, reads nothing from a sleeping chip, and watches again once woken', function (): void {
    [$apds, $chip] = settled($pin = new FakeInterruptPin(22));
    $apds->watchLight(0, 200);
    $apds->watchProximity(0, 30);
    $chip->land();

    $apds->sleep();
    $before = count($chip->transactions);

    expect($chip->last())->toBe(['w 00 30', 'f 07'])
        ->and($pin->level)->toBeTrue()
        ->and($apds->watched())->toBe([])
        ->and($apds->interrupts()->poll())->toBe([])
        ->and(count($chip->transactions))->toBe($before);

    $apds->wake();
    $chip->land();

    expect($apds->watched())->toBe([APDS9930InterruptFunction::PROXIMITY, APDS9930InterruptFunction::LIGHT])
        ->and($apds->lightWindow())->toBe([0, 200])
        ->and($pin->level)->toBeFalse()
        ->and(named($apds->interrupts()->poll()))->toBe(['apds9930.proximity', 'apds9930.light']);
});

it('drops a handler, and carries an event across as data', function (): void {
    [$apds, $chip] = settled();
    $count = 0;
    $handler = function () use (&$count): void {
        $count++;
    };
    $apds->interrupts()->on(APDS9930InterruptFunction::LIGHT, $handler)->off(APDS9930InterruptFunction::LIGHT, $handler);
    $apds->watchLight(0, 200);
    $chip->land();

    [$event] = $apds->interrupts()->poll();

    expect($count)->toBe(0)
        ->and($apds->interrupts()->handlers(APDS9930InterruptFunction::LIGHT))->toBe([])
        ->and(APDS9930InterruptEvent::fromData($event->toData()))->toEqual($event)
        ->and(APDS9930InterruptEvent::fromData(json_decode(json_encode($event->toData()), true)))->toEqual($event)
        ->and($event->uuid())->toStartWith('apds9930.light.');
});

it('carries a reading with an engine off across as data', function (): void {
    [$apds, $chip] = sensor(settings: new DeptOfScrapyardRobotics\Sensors\APDS9930\APDS9930Settings(light: false));
    $apds->measure();
    $apds->watchProximity(0, 30);
    $chip->land();

    [$event] = $apds->interrupts()->poll();

    expect($event->reading->light)->toBeNull()
        ->and(APDS9930InterruptEvent::fromData($event->toData()))->toEqual($event);
});
