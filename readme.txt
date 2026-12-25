=== Family Accounts for WooCommerce ===
Contributors: hamadmirza
Tags: woocommerce, children, family, checkout, academy
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.4.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Parents register their children, manage them on one page, and choose which child each order is for at checkout.

== Description ==

Replaces two earlier plugins: WC Child Subscription Manager and WC Child Order Assignment.

* Parents add, edit and delete their own children in My Account > Children and on one page: [wc_my_children]
* Parents can add a child during checkout without leaving it
* Customers with children choose one when buying a subscription or a training product, in both the classic and the block checkout
* Customers without children, and guests, check out as normal
* The child is shown on the order in admin, in My Account and in order emails
* With WooCommerce Subscriptions, the child carries over to the subscription and its renewals
* Only administrators and the child's own parent can edit a child. Administrators assign a child to any parent account
* Children's records are private: no public pages, search results, sitemap or REST API access

= Stored data =

Children are `wc_child` posts. The owner is `_parent_user_id`; details are `_relationship`, `_dob`, `_gender`, `_age` and `_club`.
Orders and subscriptions store `_selected_child_id` and `_selected_child_name`.
Deactivating or deleting the plugin does not delete any of this.

= For developers =

`add_filter( 'fawc_child_required', '__return_false' );` makes choosing a child optional at checkout.
`fawc_relationships` (array) changes the list of relationships.
`fawc_product_needs_child` (bool, WC_Product) decides product by product.

== Installation ==

1. Back up the site.
2. Upload and activate. The two old plugins are deactivated automatically and existing data is carried over.
3. Go to Children > Settings to see the migration result and check the Manage Children page.
4. On the same screen, tick your training categories. Until you do, every order asks for a child.
5. Go to Children > No parent assigned and assign any child listed there.

To go back, deactivate this plugin and activate the two old ones. Note that this makes children's names public again.

== Changelog ==

= 2.4.0 =
* Only administrators and the child's own parent can see and edit a child. Shop managers no longer can; they still see the child's name on orders.

= 2.3.0 =
* New: the account holder's relationship to the child (mother, father, aunt, uncle and so on).

= 2.2.0 =
* New: a Children section in My Account.
* New: an Add a child button at checkout, in both the classic and the block checkout.

= 2.1.0 =
* A child is only asked for when the cart has a subscription or a product from a chosen training category.

= 2.0.0 =
* Merged the two plugins into one, with one set of order keys and one Manage Children page.
* Privacy: children are no longer exposed through the REST API, public pages, search or feeds.
* Fixed: customers without children could not check out.
* Fixed: Delete did not work. It is now protected by a nonce and an ownership check.
* Fixed: a front-end edit by a user with editing rights unlinked the child from the parent.
* Fixed: an invalid child was silently ignored at checkout; it now shows an error.
* New: parent assignment in admin, block checkout, HPOS support, translations.
* New: age is worked out from the date of birth.
* Migration from `_child_id` / `_child_name` used by early versions.
