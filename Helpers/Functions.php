<?php

/**
 * webtrees: online genealogy
 * Copyright (C) 2025 webtrees development team
 *                    <http://webtrees.net>
 *
 * Copyright (C) 2025 Markus Hemprich
 *                    <http://www.familienforschung-hemprich.de>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 *
 *
 * Functions to be used in webtrees custom modules
 *
 */

declare(strict_types=1);

namespace Jefferson49\Webtrees\Helpers;

use Exception;
use Fig\Http\Message\RequestMethodInterface;
use Fisharebest\Collection\Collection;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Enums\AccessLevel;
use Fisharebest\Webtrees\Fact;
use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\Html;
use Fisharebest\Webtrees\Module\ModuleInterface;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Validator;
use Fisharebest\Webtrees\Webtrees;
use Fisharebest\Webtrees\User;
use Illuminate\Database\Capsule\Manager as IlluminateDB;
use Illuminate\Support\Collection as IlluminateCollection;
use Illuminate\Contracts\Container\BindingResolutionException;
use Jefferson49\Webtrees\Log\CustomModuleLogInterface;
use Psr\Clock\ClockInterface;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Http\Message\ServerRequestInterface;

use function time;


/**
 * Functions to be used in webtrees custom modules
 */
class Functions
{
    /**
     * Get an object from the container
     *
     * @param string $id
     *
     * @throws NotFoundExceptionInterface   No entry was found for this identifier (webtrees >= 2.2.0)
     * @throws ContainerExceptionInterface  Error while retrieving the entry       (webtrees >= 2.2.0)
     * @throws BindingResolutionException   No entry was found for this identifier (webtrees < 2.2.0)
     *
     * @return mixed
     */
    public static function getFromContainer(string $id): mixed {

        if (version_compare(Webtrees::VERSION, '2.2.0', '>=')) {
            return Registry::container()->get($id);
        }
        else {
            return app($id);
        }
    }

    /**
     * Register an object in the container
     *
     * @param string $id
     * @param mixed  $object
     *
     * @return void
     */
    public static function registerInContainer(string $id, $object): void {

        if (version_compare(Webtrees::VERSION, '2.2.0', '>=')) {
            Registry::container()->set($id, $object);
        }
        else {
            app()->instance($id, $object);
        }
    }

    /**
     * Check if container has a certain interface
     *
     * @param string $id
     *
     * @return bool
     */
    public static function containerHas(string $id): bool {

        try {
            return self::getFromContainer($id) !== null;        }
        catch (Exception $ex) {
            return false;
        }
    }

    /**
     * Provide a webtrees module with CustomModuleLogInterface
     */
    public static function moduleLogInterface(ModuleInterface $module): ?CustomModuleLogInterface
    {
        if (!in_array(CustomModuleLogInterface::class, class_implements($module))) {
            return null;
        }

        /** @var CustomModuleLogInterface $module To avoid IDE warnings */
        return $module;
    }

    /**
     * All users
     *
     * @return Collection<int,User>|IlluminateCollection<int,User>|
     */
    public static function getAllUsers(): Collection|IlluminateCollection
    {
        $user_service = self::getFromContainer(UserService::class);
        return $user_service->all();
    }

	/**
     * Get an array [name => title] for all trees, for which the current user is manager
     *
     * @param Collection|IlluminateCollection $trees The trees, for which the list shall be generated
     *
     * @return array            error message
     */
    public static function getTreeNameTitleList(Collection|IlluminateCollection $trees): array {

        $tree_list = [];

        foreach($trees as $tree) {
            if (Auth::isManager($tree)) {
                $tree_list[$tree->name()] = $tree->name() . ' (' . $tree->title() . ')';
            }
        }

        return $tree_list;
    }

    /**
     * Get a module setting for a module. Return a default if the setting is not set.
     *
     * @param string $module_name
     * @param string $setting_name
     * @param string $default
     *
     * @return string
     */
    final public static function getPreferenceForModule(string $module_name, string $setting_name, string $default = ''): string
    {
        //Code from:  Fisharebest\Webtrees\Module\AbstractModule->getPreference
        //Last check: 2026-11-28

        if (version_compare(Webtrees::VERSION, '2.3', '>=')) {
            return DB::query()
                ->from('module_setting')
                ->whereEqual('module_name', $module_name)
                ->whereEqual('setting_name', $setting_name)
                ->value('setting_value') ?? $default;
        }
        else {
            return IlluminateDB::table('module_setting')
                ->where('module_name', '=', $module_name)
                ->where('setting_name', '=', $setting_name)
                ->value('setting_value') ?? $default;
        }
    }

    /**
     * Return the privatized GEDCOM of a Gedcom record
     *
     * @param GedcomRecord $record        Gedcom structure
     * @param int          $access_level  Access level of the user
     *
     * @return string
     */
    public static function getPrivatizedGedcom(GedcomRecord $record, int $access_level) : string {

        if (version_compare(Webtrees::VERSION, '2.3', '>=')) {
            return $record->privatizeGedcom(AccessLevel::from($access_level));
        }
        else {
            return $record->privatizeGedcom($access_level);
        }
    }

    /**
     * The facts and events for this record.
     *
     * @param GedcomRecord  $record
     * @param array<string> $filter
     * @param bool          $sort
     * @param ?int          $access_level
     * @param bool          $ignore_deleted
     *
     * @return Collection<int,Fact>|IlluminateCollection<int,Fact>
     */
    public static function getRecordFacts(
        GedcomRecord $record,
        array $filter = [],
        bool $sort = false,
        ?int $access_level = null,
        bool $ignore_deleted = false
    ): Collection|IlluminateCollection {

        if (version_compare(Webtrees::VERSION, '2.3', '>=')) {
            return $record->facts($filter, $sort, $access_level === null ? null : AccessLevel::from($access_level), $ignore_deleted);
        }
        else {
            return $record->facts($filter, $sort, $access_level, $ignore_deleted);
        }
    }

    /**
     * Register a route
     *
     * @param string $path
     * @param string $name
     * @param        $handler
     * @param array  $middleware
     *
     * @return void
     */
    public static function registerRoute(string $path, string $name, $handler = null, array $middleware = []): void {

        $router = Registry::routeFactory()->routeMap();

        if (version_compare(Webtrees::VERSION, '2.3', '>=')) {

            $router->add($path, $name, $middleware);
            return;
        }
        else {
            $router
            ->get($name, $path, $handler)
            ->allows(RequestMethodInterface::METHOD_POST)
            ->extras(['middleware' => $middleware]);
            return;
        }
    }

    /**
     * Get the currrent timestamp
     *
     * @return string
     */
    public static function getCurrentTimestamp(): string {

        if (version_compare(Webtrees::VERSION, '2.3', '>=')) {

            $clock = Registry::container()->get(ClockInterface::class);

            return (string) $clock->now()->getTimestamp();
        }
        else {
            return (string) time();
        }
    }

    /**
     * Get the webtrees URL
     *
     * Do not use until webtrees finally decides how to build non-pretty URLs in webtrees 2.3ff
     *
     * @param ServerRequestInterface $request
     * @param ?bool                  $pretty_urls
     *
     * @return string
     */
    public static function getWebtreesUrl(ServerRequestInterface $request, ?bool $pretty_urls = null): string {

        if ($pretty_urls === null) {
            $pretty_urls = Validator::attributes($request)->boolean('rewrite_urls', false);
        }

        $base_url    = Validator::attributes($request)->string('base_url');
        $path        = version_compare(Webtrees::VERSION, '2.3', '>=') ? '' : parse_url($base_url, PHP_URL_PATH) ?? '';
        $parameters  = ['route' => $path];
        $url         = $base_url . '/index.php';

        return $pretty_urls ? $base_url : Html::url($url, $parameters);
    }
}
