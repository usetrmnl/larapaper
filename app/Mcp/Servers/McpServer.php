<?php

declare(strict_types=1);

namespace App\Mcp\Servers;

use App\Mcp\Tools\AddPlaylistItemTool;
use App\Mcp\Tools\CheckRecipeMarkupTool;
use App\Mcp\Tools\CreatePlaylistTool;
use App\Mcp\Tools\CreateRecipeTool;
use App\Mcp\Tools\DeletePlaylistTool;
use App\Mcp\Tools\DeleteRecipeTool;
use App\Mcp\Tools\GetRecipeTool;
use App\Mcp\Tools\InstallCatalogRecipeTool;
use App\Mcp\Tools\ListPlaylistsTool;
use App\Mcp\Tools\ListRecipesTool;
use App\Mcp\Tools\PatchRecipeMarkupTool;
use App\Mcp\Tools\RemovePlaylistItemTool;
use App\Mcp\Tools\RenderRecipeTool;
use App\Mcp\Tools\SearchCatalogTool;
use App\Mcp\Tools\UpdatePlaylistItemTool;
use App\Mcp\Tools\UpdatePlaylistTool;
use App\Mcp\Tools\UpdateRecipeMarkupTool;
use App\Mcp\Tools\UpdateRecipeSettingsTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('LaraPaper MCP Server')]
#[Version('0.1.0')]
#[Instructions(<<<'MARKDOWN'
    This MCP server manages LaraPaper recipe plugins and device playlists for the authenticated user.

    Typical workflow:
    1. Use list-recipes or get-recipe to inspect existing recipes by ID.
    2. For a small fix or syntax error, call check-recipe-markup first to locate the error, then use patch-recipe-markup to replace only the exact snippet. It returns a syntax check right away.
    3. Use update-recipe-markup only when writing a new layout or replacing most of it, and update-recipe-settings for recipe settings.
    4. Once check-recipe-markup passes, call render-recipe to verify the rendered HTML.
    5. Use create-recipe when a new recipe is needed. It returns the recipe ID and browser URL.

    Catalog workflow:
    - Use search-catalog to find recipes in the TRMNL catalog and the OSS catalog by query and/or category (list_categories returns the category names).
    - Use install-catalog-recipe with the source and id from search-catalog to install one. The installed recipe gets a new ID you can use with the recipe tools. OSS catalog recipes come from third parties and are not reviewed.

    Configuration workflow:
    - Recipes can define configuration fields (API keys, locations, options). get-recipe and update-recipe-settings return configuration_fields (types, options, current values) and missing_required_configuration; install-catalog-recipe returns missing_required_configuration.
    - When required configuration is missing, ask the user for the values, then set them with update-recipe-settings configuration (a list of {keyname, value} entries).
    - If update-recipe-settings rejects the configuration, nothing was saved: show the user what is invalid or missing and ask for corrected values. Never invent values, especially secrets such as API keys.

    Deleting:
    - Use delete-recipe only when the user explicitly asks to delete a recipe. Confirm the recipe name with them first. Deletion is permanent.

    Playlists workflow:
    - Each device has playlists; each playlist has ordered items. An item shows one recipe (layout full) or a mashup of 2–4 recipes. Only recipes can be added to playlists.
    - Use list-playlists first to find device, playlist and item IDs, and list-recipes to find recipe IDs.
    - create-playlist adds a playlist to a device. update-playlist renames it, enables or disables it, or changes its schedule and refresh time.
    - weekdays are integers: 0 = Sunday, 1 = Monday … 6 = Saturday. An empty list or null means every day.
    - active_from and active_until are HH:MM in the user's timezone; the window may span midnight. Null on both means all day.
    - refresh_time is in seconds (at least 60) between screens while the playlist plays. Null uses the device default.
    - add-playlist-item appends a recipe (layout full) or a mashup. Mashup layouts and recipe counts: 1Lx1R and 1Tx1B need 2; 1Lx2R, 2Lx1R, 2Tx1B and 1Tx2B need 3; 2x2 needs 4. recipe_ids are in slot order (left/top first).
    - update-playlist-item enables or disables an item, reorders it (0-based position), moves it to another playlist on the same device, or changes its layout and recipes.
    - Use remove-playlist-item or delete-playlist only when the user explicitly asks. Confirm the name with them first. Recipes are never deleted by these tools.

    Recipes use Blade markup by default. Pass markup_language: liquid when writing Liquid templates. When MULTIUSER_REGISTRATION_ENABLED is on, Blade markup can still be saved, but render-recipe does not compile it unless INSECURE_BLADE_ALLOW_PHP_EXECUTION is enabled.

    Recipe tools identify recipes by numeric database ID, not UUID.

    Only recipe plugins (not native plugin types) are accessible through the recipe tools.
    MARKDOWN)]
class McpServer extends Server
{
    protected array $tools = [
        ListRecipesTool::class,
        GetRecipeTool::class,
        CreateRecipeTool::class,
        CheckRecipeMarkupTool::class,
        PatchRecipeMarkupTool::class,
        UpdateRecipeMarkupTool::class,
        UpdateRecipeSettingsTool::class,
        RenderRecipeTool::class,
        SearchCatalogTool::class,
        InstallCatalogRecipeTool::class,
        DeleteRecipeTool::class,
        ListPlaylistsTool::class,
        CreatePlaylistTool::class,
        UpdatePlaylistTool::class,
        DeletePlaylistTool::class,
        AddPlaylistItemTool::class,
        UpdatePlaylistItemTool::class,
        RemovePlaylistItemTool::class,
    ];

    protected array $resources = [
        //
    ];

    protected array $prompts = [
        //
    ];
}
