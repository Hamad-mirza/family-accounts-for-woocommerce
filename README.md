# Family Accounts for WooCommerce

Parents add their children to their account and choose which child each order is for at checkout. Built for academies, clubs and schools where an adult buys training for one or more children.

**License:** GPL-2.0-or-later · **Version:** 2.4.0 · **Requires:** WordPress 6.5+, WooCommerce 8.9+, PHP 7.4+

It replaces two earlier plugins, **WC Child Subscription Manager** and **WC Child Order Assignment**, and carries their data over.

## Features

**For parents**
- Add, edit and delete their own children in **My Account > Children**, or on any page with the `[wc_my_children]` shortcode
- Record each child's name, relationship, date of birth, gender, age and club
- Choose a child at checkout, or add a new one there without leaving the page

**For administrators**
- See and edit every child, and assign a child to any customer account
- See the child on each order and in the orders list
- Choose which product categories count as training

**At checkout**
- Works with the classic checkout and the block checkout
- Asks for a child only when the cart has a subscription or a training product
- Customers without children, and guests, can still check out

**After the order**
- The child's name appears on the thank-you page, in My Account, in order emails and on the order in admin
- With WooCommerce Subscriptions, the child carries over to the subscription and its renewals

## Installation

1. Back up the site and test on staging first.
2. Go to **Plugins > Add New > Upload Plugin** and choose the zip.
3. Activate it. If the two old plugins are active, they are switched off and their data is carried over.
4. Go to **Children > Settings** and tick your training categories. Until you do, every order asks for a child.
5. Open **Children > No parent assigned** and give each child listed there a parent.

## Who can see and edit children

| Role | Access |
|---|---|
| Parent | Their own children only |
| Administrator | All children |
| Shop manager | The child's name on orders only |
| Everyone else | None |

Children have no public pages and do not appear in site search, feeds, the sitemap or the REST API.

## Products and subscriptions

| Product | Asks for a child |
|---|---|
| Product in a ticked category or its subcategories | Yes |
| WooCommerce Subscriptions product | Yes |
| Any other product | No |

Simple and variable products both work. WooCommerce Subscriptions is optional and can be added at any time. Put subscription products in a ticked category too, so the child is asked for whichever subscription plugin is used.

Each order holds one child.

## Stored data

Children are posts of type `wc_child`.

| Where | Keys |
|---|---|
| Child | `_parent_user_id`, `_relationship`, `_dob`, `_gender`, `_age`, `_club` |
| Order and subscription | `_selected_child_id`, `_selected_child_name` |

Deactivating or deleting the plugin does not delete this data. High-Performance Order Storage (HPOS) is supported.

## For developers

```php
// Make choosing a child optional.
add_filter( 'fawc_child_required', '__return_false' );

// Decide product by product.
add_filter( 'fawc_product_needs_child', function ( $needs, $product ) {
	return 123 === $product->get_id() ? false : $needs;
}, 10, 2 );

// Change the list of relationships.
add_filter( 'fawc_relationships', function ( $list ) {
	$list['coach'] = 'Coach';
	return $list;
} );
```

## Known limits

- Automatic renewals were tested with WooCommerce's public subscriptions library, not the paid plugin. Test one renewal on staging.
- With other subscription plugins, renewals may not carry the child.
- On WooCommerce older than 9.9, the block checkout shows the child field on every order, as optional when no child is needed.

## Changelog

### 2.4.0
- Only administrators and the child's own parent can see and edit a child.

### 2.3.0
- Added the relationship to the child.

### 2.2.0
- Added **Children** to My Account and **Add a child** at checkout.

### 2.1.0
- A child is asked for only for subscriptions and training products.

### 2.0.0
- Merged the two earlier plugins, with one set of order keys and one Manage Children page.
- Children's records are no longer public.
- Fixed checkout for customers without children, and fixed Delete.
- Added parent assignment, block checkout, HPOS support and translations.

## Author

**Muhammad Hamad** · [mrhammad.com](https://mrhammad.com) · Developed at [Innovatek Solutions](https://innovateksol.com)
