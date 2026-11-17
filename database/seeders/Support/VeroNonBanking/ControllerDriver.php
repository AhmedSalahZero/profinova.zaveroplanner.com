<?php

namespace Database\Seeders\Support\VeroNonBanking;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Runs a FinVero controller action the way the screen's POST reaches it (same validation and saving code),
 * acting as the given user. Used by the seeder so the seeded study is built by FinVero's own code paths.
 *
 * Route middleware is not run here: the seeder is trusted code that only writes to its own seed companies.
 */
final class ControllerDriver
{
    public function __construct(private readonly User $user)
    {
    }

    /**
     * @param class-string $controller
     * @param array<string, int> $routeParams e.g. ['companyId' => 1, 'studyId' => 2]
     */
    public function post(string $controller, string $method, string $uri, array $routeParams, array $payload = []): mixed
    {
        $request = Request::create($uri, 'POST', $payload);
        $request->headers->set('referer', url($uri));          // back() / redirect()->back() target
        $request->setUserResolver(fn () => $this->user);
        $request->setLaravelSession(app('session.store'));

        app()->instance('request', $request);
        Auth::setUser($this->user);
        session()->forget('errors');

        $label = class_basename($controller)."@{$method}";
        try {
            $response = app()->call([app($controller), $method], ['request' => $request] + $routeParams);
        } catch (ValidationException $e) {
            throw new RuntimeException("{$label} refused the seeded data: ".json_encode($e->errors(), JSON_UNESCAPED_UNICODE), 0, $e);
        }

        // back()->withErrors(...) does not throw: the errors only reach the session.
        if (session()->has('errors')) {
            $errors = session()->get('errors');
            $messages = method_exists($errors, 'all') ? $errors->all() : (array) $errors;
            session()->forget('errors');
            // errors put in the session by a controller as a plain array can be nested (field => [messages])
            throw new RuntimeException("{$label} refused the seeded data: ".implode(' | ', \Illuminate\Support\Arr::flatten($messages)));
        }

        if ($response instanceof JsonResponse && ($response->getData(true)['success'] ?? true) === false) {
            throw new RuntimeException("{$label} answered success=false: ".$response->getContent());
        }

        return $response;
    }
}
