<?php
/**
 * Admin screens.
 *
 * @package Lafu_Lantern
 */

defined( 'ABSPATH' ) || exit;

/**
 * One menu in the LAFU look: Home, Find products, Products, Orders and Settings (with its own side
 * menu). Keys and tokens are only ever entered in a dialog. Settings forms post to admin-post.php
 * with nonces; searching, importing, syncing, ordering and moving use the REST routes.
 */
class Lafu_Lantern_Admin {

	const PAGE        = 'lafu-lantern';
	const PRODUCT_URL = 'https://www.lanetti.fi/products/lantern';
	const ORDER_URL   = 'https://www.lanetti.fi/order?product=lafu-lantern&cycle=yearly&plan=';
	const ACCOUNT_URL = 'https://oma.lanetti.fi/licenses';
	const FREE_PLAN   = 'lantern_free_300';

	/**
	 * Admin menu icon: the Lantern mark as a base64 SVG, so WordPress paints it in the menu colours.
	 */
	const MENU_ICON = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjYwIDQwIDE0ODggMTY1MCIgZmlsbD0iIzAwMDAwMCIgcm9sZT0iaW1nIiBhcmlhLWxhYmVsPSJMYW50ZXJuIj48dGl0bGU+TGFudGVybjwvdGl0bGU+PGcgdHJhbnNmb3JtPSJ0cmFuc2xhdGUoMC4wMDAwMDAsMTcxNi4wMDAwMDApIHNjYWxlKDAuMTAwMDAwLC0wLjEwMDAwMCkiIHN0cm9rZT0ibm9uZSI+IDxwYXRoIGQ9Ik04MDkwIDE1OTMwIGMtMzc1IC0xOSAtODA0IC0xNjAgLTExMTUgLTM2NyAtMjg4IC0xOTIgLTQ0NSAtMzQ1IC02MzYgLTYyMyAtNjQgLTkzIC0xOTAgLTMyMSAtMjA0IC0zNzAgLTQgLTE0IC0yOSAtODUgLTU2IC0xNTcgLTc3IC0yMDggLTEwMyAtMzYxIC0xMDMgLTYwOCAwIC0zNjIgNjkgLTY5MyAxOTcgLTkzNiA3OSAtMTUyIDY0IC0xNjcgLTM4OCAtMzk1IC0xODcgLTk0IC0zOTggLTIwMiAtNDcwIC0yMzkgLTcxIC0zOCAtMTY0IC04NSAtMjA2IC0xMDYgLTQxIC0yMSAtMTA4IC01OCAtMTQ5IC04MyAtNDEgLTI1IC03OSAtNDYgLTg1IC00NiAtNiAwIC00MiAtMTkgLTgwIC00MiAtMzkgLTIyIC0xMTcgLTY2IC0xNzUgLTk2IC0xODIgLTk1IC0zNzIgLTE5MyAtNDQ1IC0yMjkgLTM4IC0xOSAtODEgLTQzIC05NSAtNTMgLTM1IC0yNSAtMjEyIC0xMjIgLTM2NSAtMjAwIC03MSAtMzcgLTE3NSAtOTEgLTIzMCAtMTIwIC01NSAtMjkgLTEzNiAtNzEgLTE4MCAtOTMgLTQ0IC0yMiAtOTggLTUyIC0xMjAgLTY3IC0yMiAtMTUgLTc0IC00NCAtMTE1IC02NSAtNDEgLTIxIC04NyAtNDYgLTEwMyAtNTcgLTE1IC0xMSAtNzYgLTQ1IC0xMzUgLTc1IC0xOTQgLTEwMSAtMzc2IC0xOTQgLTQ3NSAtMjQ0IC0yNzAgLTEzNSAtMzU1IC0zNzAgLTI0NyAtNjgyIDE2IC00NiA0MCAtMTI5IDU0IC0xODUgODMgLTMyNyAzMDUgLTY3MCA2MjEgLTk2MCAxMzQgLTEyMiAxNDYgLTE0OCAxOTAgLTQyMiAxOSAtMTE4IDQ2IC0yNzMgNjAgLTM0NSA2MSAtMzE2IDc1IC0zOTggOTEgLTUyNSA5IC03NCAyNSAtMTY2IDM1IC0yMDUgMzUgLTEyNiA1OCAtMjM4IDczIC0zNTcgMTcgLTEyOCAzMiAtMTk4IDcwIC0zMzAgMTQgLTQ4IDMzIC0xNDAgNDEgLTIwNSA5IC02NCAzMiAtMTc2IDUwIC0yNDcgMzUgLTEzNSA2OSAtMzE2IDgwIC00MjEgMTIgLTExMyAzNiAtMjQwIDY1IC0zNDUgMTYgLTU4IDM0IC0xNDkgNDAgLTIwMyA2IC01NCAyMiAtMTQxIDM1IC0xOTUgMTMgLTU0IDMxIC0xNDAgNDAgLTE5MiA5IC01MiAyNSAtMTI0IDM2IC0xNjAgMTAgLTM2IDI2IC0xMTIgMzQgLTE3MCA5IC01OCAyOSAtMTYxIDQ1IC0yMzAgMTYgLTY5IDQzIC0yMTcgNjAgLTMzMCAxNyAtMTEzIDUxIC0yOTcgNzUgLTQxMCA3NCAtMzUyIDY5IC0zNzcgLTkzIC00MjYgLTI5MyAtODkgLTU3MyAtMzQwIC02NzIgLTYwMSAtNzQgLTE5NiAtNzAgLTQ4MiAxMCAtNjY4IDI1IC01OCAxMzQgLTE5MCAxOTQgLTIzNSAxNDEgLTEwNSA1MzAgLTIzMSA4MDggLTI2MCAxNDYgLTE1IDIzNSAtMjggMzczIC01NSA2NiAtMTMgMTU4IC0yNiAyMDUgLTMwIDQ3IC00IDEzNyAtMTUgMjAwIC0yNSA2MyAtMTEgMjAxIC0yNiAzMDUgLTM1IDEwNSAtOSAyNTMgLTI2IDMzMCAtNDAgMjA2IC0zNSA3MjIgLTc1IDk3MCAtNzUgNjYgMCAyMzUgLTYgMzc1IC0xNSA2NDIgLTM3IDIzMTIgLTQwIDI3NDkgLTUgNjggNSAyNDggMTQgNDAwIDIwIDE1MiA2IDM1NyAxOSA0NTYgMjkgOTkgMTEgMjE2IDIyIDI2MCAyNiA0NCAzIDE1NyAxNyAyNTAgMzAgOTQgMTMgMjMxIDI5IDMwNyAzNSA3NSA2IDE3OCAxOSAyMzAgMjkgNTEgMTEgMTEzIDIyIDEzOCAyNSAyODEgMzUgOTYyIDE2MyAxMDcwIDIwMSAxNTkgNTYgMzY5IDIyOCA0NTQgMzc0IDc5IDEzMyA5MCAxNzQgODkgMzI2IC0xIDE3OCAtMTggMjUxIC05NyA0MTAgLTExMSAyMjMgLTI0NyAzNTIgLTUwNCA0NzcgLTIyNSAxMDkgLTIzMCAxMjAgLTE3MSAzNTggMTcgNjkgNDYgMjE1IDY0IDMyNSAxOSAxMTAgNDggMjYxIDY1IDMzNSAxNyA3NCA0OSAyMzkgNzEgMzY3IDIyIDEyOCA1NSAyOTcgNzMgMzc1IDE5IDc5IDM5IDE4NCA0NiAyMzMgNiA1MCAyNyAxNjQgNDYgMjU1IDQ2IDIyMyA3MiAzNjUgODQgNDY5IDYgNDcgMjQgMTMzIDQwIDE5MSAxNiA1OCAzOCAxNjYgNDkgMjQxIDExIDc0IDI5IDE3MSA0MCAyMTUgMTEgNDMgMjcgMTE1IDM1IDE1OSA4IDQ0IDI2IDEyNyA0MCAxODUgMTMgNTggMjcgMTM3IDMxIDE3NSAzIDM5IDE5IDEyMCAzNSAxODAgMTYgNjEgMzYgMTY2IDQ1IDIzNSA5IDY5IDI5IDE5MCA0NiAyNzAgMzQgMTYxIDQ3IDIzOSA3OSA0NDUgMTEgNzcgMzIgMTg3IDQ1IDI0NSAxMyA1OCAyOSAxNTAgMzUgMjA1IDIwIDE3MSAzMCAxODggMjA1IDM2MCAyMjUgMjIxIDM2MyAzOTggNDY4IDU5OCA2MiAxMTggMTg2IDQ1OCAyMDggNTcyIDE4IDk0IDE4IDMxNSAwIDM4MCAtMjIgNzYgLTEyNCAxNzEgLTI1MCAyMzIgLTEwMSA0OSAtNTI4IDI3MyAtNzQxIDM4OCAtNjkgMzggLTE2NSA4OSAtMjE1IDExNSAtMjIyIDExNSAtMzExIDE2MiAtMzIwIDE3MCAtNSA1IC02NiAzNyAtMTM1IDcyIC02OSAzNSAtMTcyIDg5IC0yMzAgMTIwIC05OSA1MiAtMTQ2IDc4IC00MTAgMjIzIC01OCAzMiAtMTYxIDg3IC0yMzAgMTIzIC0zMDAgMTU1IC0zNTcgMTg1IC01NzUgMzAyIC0yNTUgMTM3IC0zNTMgMTg4IC02NTkgMzQzIC0yMjcgMTE1IC0yNTAgMTMwIC0yNzMgMTg0IC0xOSA0NyAtMTEgOTEgMzIgMTY4IDM3IDY2IDEzMiAzNjEgMTY3IDUxOSA0MCAxNzkgMjkgNTc1IC0yMiA3OTEgLTEyNCA1MjQgLTQyNSA5NjMgLTkxNSAxMzM2IC0xODYgMTQxIC01NDYgMzAzIC03NTUgMzQwIC0zNiA2IC0xMTUgMjQgLTE3NyA0MCAtMTUxIDM4IC0zNDMgNTEgLTU5MyAzOXogbTQ1NyAtMTAxMCBjMjkzIC03NCA0NjAgLTE2NCA2NjYgLTM2MCAxNzQgLTE2NSAyODAgLTM1NSAzNjggLTY2MCAyMiAtNzUgMTYgLTM1MCAtOSAtNDMwIC0zNiAtMTE4IC0xMDQgLTI5NSAtMTI0IC0zMjMgLTQ5IC02OSAtMTM1IC03NyAtMjU0IC0yNCAtOTcgNDMgLTEyMSA1MCAtMjU0IDc3IC01OCAxMiAtMTQzIDMzIC0xOTAgNDYgLTM0NiA5NiAtNzU2IDk0IC0xMDQ0IC02IC0zMiAtMTEgLTExMyAtMzEgLTE4MCAtNDUgLTgxIC0xNyAtMTUxIC00MCAtMjExIC02OCAtMTcwIC03OSAtMjE5IC02MSAtMjg0IDEwNyAtODEgMjA4IC0xMDcgNDY4IC02OCA2ODIgMzYgMTk4IDE3OSA0NjAgMzQ0IDYyOSAyMDAgMjA3IDM1NCAyOTMgNjYzIDM3MiAyNzYgNzAgMzEwIDcwIDU3NyAzeiBtLTE3OCAtMzM0NCBjMzEgLTggMTMwIC0zMSAyMjEgLTUwIDkxIC0yMCAyMDMgLTQ3IDI1MCAtNjEgNDcgLTE0IDE0MiAtMzkgMjEyIC01NSA3MCAtMTYgMTcyIC00MyAyMjcgLTYwIDU0IC0xNiAxNTAgLTQxIDIxMiAtNTUgMTA0IC0yMyAyNDQgLTY2IDU2OSAtMTc2IDYzIC0yMSAxNjUgLTUwIDIyNSAtNjUgNjEgLTE0IDE1MSAtNDEgMjAwIC01OSA1MCAtMTkgMTQ5IC01NCAyMjAgLTc5IDcyIC0yNCAyMjIgLTc3IDMzNSAtMTE2IDExMyAtMzkgMjYyIC04OSAzMzEgLTExMCA2OSAtMjIgMTU2IC01MiAxOTUgLTY5IDM4IC0xNiAxMDMgLTM5IDE0NCAtNTEgNDEgLTEyIDEyNiAtNDIgMTkwIC02NSA2MyAtMjQgMTQ0IC01MSAxODAgLTYwIDM2IC05IDExMCAtMzQgMTY1IC01NSA1NSAtMjEgMTUwIC01NCAyMTAgLTczIDE4NCAtNTkgNDIxIC0xNDUgNDgyIC0xNzUgMzIgLTE2IDkzIC00MSAxMzYgLTU3IDEyNSAtNDUgMTcyIC0xMjcgMTE5IC0yMDggLTE4IC0yNyAtMTczIC0xNTIgLTQyOSAtMzQ3IC0xOTAgLTE0NCAtMjA3IC0xNzIgLTIyMyAtMzcwIC01IC02NCAtMTggLTE3MyAtMjkgLTI0MSAtMTEgLTY4IC0yNSAtMjA5IC0zMSAtMzE0IC02IC0xMDQgLTE1IC0yMTggLTIxIC0yNTMgLTUgLTM1IC0xNCAtMTIwIC0xOSAtMTg5IC01IC03MCAtMjEgLTE4MSAtMzQgLTI0NyAtMjMgLTExNyAtMzMgLTIwMCAtNTcgLTQ4NiAtNiAtODQgLTIyIC0xNzkgLTQwIC0yNTAgLTIzIC04OSAtMzMgLTE2MCAtNDUgLTMyNSAtMjIgLTMxOCAtNDIgLTUxOCAtNzQgLTc1NSAtMzQgLTI0NyAtNTQgLTQwMSAtNzYgLTU4NSAtOCAtNzEgLTI0IC0xNzAgLTM1IC0yMTggLTE4IC04NCAtNDAgLTIzNyAtNTQgLTM3NyAtMyAtMzYgLTEzIC0xMDEgLTIxIC0xNDYgLTggLTQ0IC0xOCAtMTQ1IC0yNCAtMjI1IC01IC03OSAtMTggLTE4NyAtMjkgLTIzOSAtMTEgLTUyIC0yMiAtMTQ3IC0yNiAtMjEwIC03IC0xMjkgLTQxIC00ODcgLTU2IC01OTUgLTgyIC01OTcgLTgyIC01OTcgLTM3NCAtNjQwIC02MCAtOSAtMTQ0IC0yNSAtMTg2IC0zNiAtNDIgLTEwIC0xNDEgLTI2IC0yMjAgLTM0IC03OSAtOSAtMTY0IC0yMCAtMTg5IC0yNSAtMjUgLTUgLTE0NiAtMTYgLTI3MCAtMjUgLTEyNCAtOSAtMjk3IC0yNyAtMzg1IC00MSAtMjQ1IC0zOSAtMzI2IC00MyAtMTEyMCAtNTUgLTU2NiAtOSAtODc0IC05IC0xMzEwIDAgLTMxMyA2IC02ODcgMTEgLTgzMCAxMSAtMTY4IDAgLTI5OCA1IC0zNjcgMTUgLTU5IDcgLTE3NCAxOSAtMjU1IDI1IC04MSA2IC0yMjIgMjAgLTMxMyAzMSAtOTEgMTAgLTI0NSAyNCAtMzQ0IDI5IC0yMjIgMTMgLTM4NiAzNyAtNTQ2IDgwIC0xOSA1IC0xMDggMTkgLTE5OCAzMCAtMjgzIDM2IC0zMDEgNTQgLTMzNyAzNDAgLTkgNjkgLTIzIDE1NiAtMzEgMTk1IC04IDM4IC0xOSAxMzEgLTI1IDIwNSAtNSA3NCAtMTcgMTg3IC0yNSAyNTAgLTkgNjMgLTIwIDE2NyAtMjQgMjMwIC02IDc0IC0xOCAxNDUgLTM1IDIwMCAtMjAgNjYgLTI4IDEyMSAtMzUgMjUwIC0xOCAyOTcgLTMxIDQzNCAtNTEgNTI1IC0xMSA0OSAtMjQgMTQ0IC0yOSAyMTAgLTUgNjYgLTE4IDE2MyAtMjkgMjE1IC0xMSA1MiAtMjUgMTY1IC0zMSAyNTAgLTE0IDE5OCAtMjYgMjk1IC01NSA0NTAgLTEzIDY5IC0yNiAxNzUgLTMwIDIzNSAtMyA2MSAtMTEgMTQ0IC0xNiAxODUgLTUgNDEgLTE4IDE3OSAtMjkgMzA3IC0xMSAxMjggLTI2IDI2MyAtMzQgMzAwIC04IDM3IC0yMSAxMzggLTMwIDIyMyAtMjcgMjU3IC00NiA0MTEgLTYwIDQ5MCAtOCA0MSAtMTcgMTM2IC0yMSAyMTAgLTMgNzQgLTEyIDE4MCAtMjAgMjM1IC0zNCAyNDIgLTYyIDUzMiAtNzEgNzM1IC04IDIwNyAtMjEgMjM0IC0xNTkgMzM4IC0yMzQgMTc4IC00NjIgMzg5IC01MDEgNDY0IC00NSA4NiAtMTEgMTQ2IDEwMCAxNzkgMzkgMTIgMTA5IDM3IDE1NiA1NiA0NyAyMCAxMjggNDkgMTgwIDY1IDUyIDE3IDEyMiA0MiAxNTUgNTUgMzMgMTQgMTE2IDQzIDE4NSA2NCAxMTQgMzQgMzk4IDEzMCA2MTAgMjA3IDQ3IDE3IDE3MyA1OCAyODAgOTIgMTA3IDM0IDIzMyA3NiAyODAgOTIgNDcgMTcgMTE5IDQyIDE2MCA1NSA0MSAxNCAxMjkgNDMgMTk1IDY1IDY2IDIyIDE4MyA1NyAyNjAgNzggNzcgMjEgMTY4IDUwIDIwMSA2NCAzNCAxNCAxMTUgNDEgMTgwIDYwIDY2IDIwIDE0OCA0NyAxODMgNjEgMzUgMTMgMTE0IDM5IDE3NSA1NiA2MSAxNiAxNTggNDYgMjE2IDY0IDU4IDE5IDE2MSA0NiAyMzAgNTkgNjkgMTQgMTY4IDQxIDIyMSA2MCA1MyAxOSAxNDYgNDQgMjA3IDU2IDYwIDExIDE1NiAzMyAyMTMgNDkgNTcgMTYgMTc2IDQ4IDI2NCA3MCA4OCAyMiAxNzggNDcgMjAwIDU1IDUyIDE5IDE2MiAyMCAyMzQgMnoiLz4gPHBhdGggZD0iTTgwNDAgOTI0MSBjLTkxIC0zMSAtMTc0IC02MiAtMTg1IC02OCAtMTEgLTYgLTY3IC0yNyAtMTI1IC00NyAtNTggLTIwIC0xNDggLTU0IC0yMDAgLTc2IC01MiAtMjEgLTEzMyAtNTQgLTE4MCAtNzMgLTE3NCAtNzEgLTI5NyAtMTI1IC0zNzMgLTE2NSAtNDMgLTIzIC0xMTcgLTUzIC0xNjUgLTY4IC0xNzEgLTUwIC0yMjIgLTgxIC0yMjIgLTEzNCAwIC0zOCAyNyAtNTggMTIwIC05MSA0NSAtMTUgMTAyIC00MSAxMjggLTU3IDI2IC0xNSA5MCAtNDYgMTQyIC02NyA1MiAtMjEgMTE1IC00OCAxNDAgLTYwIDI1IC0xMiA3NyAtMzIgMTE1IC00NSAzOSAtMTMgMTA2IC00MSAxNTAgLTYzIDQ0IC0yMiAxMTEgLTUwIDE0OSAtNjMgMzggLTEzIDkyIC0zNyAxMjAgLTUyIDI4IC0xNiA4MyAtNDEgMTIxIC01NiAzOSAtMTUgOTkgLTQ0IDEzNSAtNjMgMzYgLTIwIDEwMyAtNTAgMTUwIC02OCA0NyAtMTggMTE0IC00NyAxNTAgLTYzIDE3MiAtNzggNDgwIC0xNzEgNjI1IC0xODggNzcgLTkgMTkyIC0yOSAyNTUgLTQ1IDYzIC0xNyAxNzMgLTQxIDI0NSAtNTUgMTM0IC0yNiAzNTEgLTEwMCA0MDcgLTEzOCA0MiAtMjggNTUgLTY0IDM4IC0xMDUgLTE2IC00MCAtNTMgLTYyIC0xODUgLTExMSAtMTU3IC01OCAtMzIwIC0xNDYgLTU2NSAtMzA1IC0xNzAgLTExMCAtMjIwIC0xOTIgLTI0NCAtMzk1IC0xOSAtMTU3IC0zNCAtMzM3IC00MSAtNTA1IC0xMiAtMjQ3IC00MiAtMjk0IC0yNTggLTM5MyAtMTUyIC03MCAtMjEyIC04MCAtMjYxIC00MSAtNTEgNDAgLTUwIDMzIC01MSA1NDQgLTIgNTE1IC0zIDUzMiAtNTMgNjAxIC0zOSA1MyAtNDAxIDMyOSAtNjQyIDQ4OSAtMTc5IDExOCAtMjMyIDE0OCAtNDMwIDI0NiAtMzM2IDE2NSAtMzg0IDE4OCAtNDc1IDIyMCAtNDkgMTcgLTExOSA0NiAtMTU1IDY0IC0zNiAxOCAtOTAgNDAgLTEyMCA1MCAtMzAgMTAgLTkzIDM3IC0xNDAgNjAgLTQ3IDIzIC0xMTcgNTQgLTE1NSA2OCAtNjMgMjIgLTIyMSAxMDMgLTM2MCAxODMgLTY5IDQwIC0xMzQgMzggLTIzNSAtNiAtNDEgLTE3IC0xMTYgLTQ1IC0xNjcgLTYxIC0xMDEgLTMyIC0xNDggLTY1IC0xNzEgLTExOSAtMTcgLTQxIC0xOSAtNzQ2IC0yIC05MDcgNSAtNDggMTAgLTE0MCAxMCAtMjAzIDAgLTEyMyAxOSAtNTM5IDQ1IC05NzAgOCAtMTQ2IDE5IC00OTAgMjQgLTc2NSAxMCAtNjE3IC0xIC01NzQgMTcxIC02NzAgNTIgLTI5IDEyNCAtNjQgMTYwIC03OCAzNiAtMTMgOTQgLTM5IDEyOCAtNTYgMzUgLTE4IDk5IC00NSAxNDIgLTYxIDQzIC0xNiAxMDUgLTQyIDEzNyAtNTggMzIgLTE2IDEwMyAtNDQgMTU4IC02MiA1NSAtMTggMTI5IC00NyAxNjUgLTY1IDM2IC0xOCA5MCAtNDAgMTIwIC01MCAzMCAtMTAgMTA3IC00MiAxNzAgLTcwIDYzIC0yOSAxMjYgLTU2IDE0MCAtNjAgMTQgLTQgNTYgLTIzIDk0IC00MiAzOCAtMTkgMTA4IC01MCAxNTYgLTY4IDQ4IC0xOCAxMTEgLTQ1IDEzOSAtNjAgMjkgLTE0IDg4IC0zOSAxMzEgLTU1IDQzIC0xNiAxMDkgLTQ0IDE0NyAtNjMgMzcgLTE5IDEwMCAtNDYgMTQwIC02MCAzOSAtMTUgMTA0IC00MiAxNDMgLTYyIDQwIC0yMCAxMTEgLTUwIDE1OSAtNjcgNDcgLTE3IDExNSAtNDUgMTUxIC02MyAzNiAtMTggODMgLTM4IDEwNSAtNDUgMjIgLTcgNzcgLTI4IDEyMyAtNDYgOTggLTQxIDE2NCAtNDQgMjMyIC0xMyAyNSAxMiA4NCAzNiAxMzEgNTQgNDcgMTggMTEzIDQ2IDE0NSA2MyAzMiAxNiA5MSAzOSAxMjkgNTIgMzkgMTMgOTUgMzUgMTI1IDUwIDMwIDE1IDk2IDQyIDE0NSA2MCA1MCAxOCAxMTkgNDcgMTU1IDY1IDM2IDE4IDEwNiA0NyAxNTUgNjQgNTAgMTggMTA5IDQzIDEzMiA1NyAyMyAxMyA5NSA0NyAxNjAgNzUgNjQgMjcgMTIyIDU0IDEyOCA1OCA1IDUgNDggMjMgOTUgNDEgNDYgMTcgMTE1IDQ3IDE1MiA2NiAzNyAxOSAxMDAgNDcgMTQxIDYzIDQwIDE2IDg5IDM4IDEwOCA1MCAyMCAxMiA5MCA0MyAxNTUgNzAgMTQ5IDYxIDI1NyAxMDggNDA0IDE3NiA2MyAzMCAxMzggNjMgMTY1IDczIDU1IDIyIDIyMCAxMTQgMjQ5IDE0MCA1MyA0OSA1NyA4OSA3NiA4ODcgNSAyMjYgMTYgNDcxIDI0IDU0NSAxNSAxMzMgMjcgMzAxIDQ2IDY1NSA2IDk5IDE0IDQyNyAxOSA3MjkgMTEgNjAxIDEyIDU4NyAtNDcgNjUwIC0yOSAzMCAtMjk4IDE2NSAtNDQzIDIyMSAtNDcgMTggLTEwNCA0MiAtMTI1IDUzIC0yMSAxMSAtNzkgMzQgLTEyOSA1MSAtNDkgMTcgLTEyNiA0OSAtMTcwIDcwIC0yMDggMTAxIC0zNjQgMTcxIC00MDUgMTgxIC0yNSA3IC05MiAzNCAtMTUwIDYwIC01OCAyNiAtMTE2IDUxIC0xMzAgNTUgLTE0IDQgLTYzIDI3IC0xMDggNTIgLTQ2IDI0IC0xMTYgNTYgLTE1NSA3MCAtNDAgMTQgLTEwMSA0MCAtMTM3IDU4IC0zNiAxOCAtODMgMzggLTEwNSA0NSAtMjIgNiAtOTQgMzggLTE2MCA3MCAtNTQ1IDI2MyAtODAyIDM3MSAtODgzIDM2OSAtMjkgMCAtMTA5IC0yMiAtMjEyIC01OHoiLz4gPC9nPjwvc3ZnPg==';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		foreach ( array( 'license', 'license_remove', 'ae_paste', 'ae_connect', 'ae_disconnect', 'pricing', 'sync', 'settings', 'attributes', 'ext_code', 'ext_off' ) as $action ) {
			add_action( 'admin_post_lafu_lantern_' . $action, array( __CLASS__, 'save_' . $action ) );
		}
		add_filter( 'plugin_action_links_' . plugin_basename( LAFU_LANTERN_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'woocommerce_screen_ids', array( __CLASS__, 'woocommerce_screen_ids' ) );
	}

	/**
	 * Count the Lantern screen as a WooCommerce screen, so WooCommerce localizes its admin scripts
	 * (woocommerce_admin, selectWoo) when another plugin loads them here.
	 *
	 * @param array $ids Screen ids.
	 * @return array
	 */
	public static function woocommerce_screen_ids( $ids ) {
		$ids[] = 'toplevel_page_lafu-lantern';
		return $ids;
	}

	/**
	 * Menu entry.
	 */
	public static function menu() {
		$label = __( 'Lantern', 'lafu-lantern' );
		$todo  = self::orders_to_place();
		if ( $todo > 0 ) {
			$label .= ' <span class="awaiting-mod"><span class="pending-count">' . number_format_i18n( $todo ) . '</span></span>';
		}
		add_menu_page(
			__( 'LAFU Lantern', 'lafu-lantern' ),
			$label,
			'manage_woocommerce',
			self::PAGE,
			array( __CLASS__, 'render' ),
			self::MENU_ICON,
			56
		);
	}

	/**
	 * Paid orders whose AliExpress items still need ordering (cached ten minutes).
	 *
	 * @return int
	 */
	public static function orders_to_place() {
		$cached = get_transient( 'lafu_lantern_todo' );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		$count  = 0;
		$orders = wc_get_orders(
			array(
				'type'   => 'shop_order',
				'limit'  => 100,
				'status' => array( 'wc-processing', 'wc-on-hold' ),
			)
		);
		foreach ( $orders as $order ) {
			if ( in_array( Lafu_Lantern_Orders::queue_state( $order ), array( 'to_order', 'failed' ), true ) ) {
				++$count;
			}
		}
		set_transient( 'lafu_lantern_todo', $count, 10 * MINUTE_IN_SECONDS );
		return $count;
	}

	/**
	 * Settings link on the plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Open', 'lafu-lantern' ) . '</a>' );
		return $links;
	}

	/**
	 * Address of a view.
	 *
	 * @param string $view    View.
	 * @param array  $args    More query args.
	 * @return string
	 */
	public static function url( $view = '', array $args = array() ) {
		$args = array_merge( array( 'page' => self::PAGE ), '' !== $view ? array( 'view' => $view ) : array(), $args );
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Styles and script on our screen and on order screens.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		$screen   = get_current_screen();
		$is_order = $screen && in_array( $screen->id, array( 'shop_order', 'woocommerce_page_wc-orders', 'edit-shop_order' ), true );
		if ( 'toplevel_page_' . self::PAGE !== $hook && ! $is_order ) {
			return;
		}
		wp_enqueue_style( 'lafu-lantern-admin', plugins_url( 'assets/admin.css', LAFU_LANTERN_FILE ), array(), LAFU_LANTERN_VERSION );
		wp_enqueue_script( 'lafu-lantern-admin', plugins_url( 'assets/admin.js', LAFU_LANTERN_FILE ), array( 'wp-i18n' ), LAFU_LANTERN_VERSION, true );
		wp_set_script_translations( 'lafu-lantern-admin', 'lafu-lantern', LAFU_LANTERN_DIR . '/languages' );
		wp_localize_script(
			'lafu-lantern-admin',
			'lafuLantern',
			array(
				'rest'     => esc_url_raw( rest_url( Lafu_Lantern_Rest::NS ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'currency' => get_woocommerce_currency(),
				'locale'   => str_replace( '_', '-', get_user_locale() ),
				'canPub'   => current_user_can( 'publish_products' ),
				'stores'   => 'toplevel_page_' . self::PAGE === $hook ? Lafu_Lantern_Bulk::known_stores() : array(),
			)
		);
	}

	/**
	 * Current view.
	 *
	 * @return string
	 */
	private static function view() {
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view switch only.
		return array_key_exists( $view, self::views() ) ? $view : '';
	}

	/**
	 * Views in the header menu.
	 *
	 * @return array
	 */
	private static function views() {
		return array(
			''         => __( 'Home', 'lafu-lantern' ),
			'find'     => __( 'Find products', 'lafu-lantern' ),
			'products' => __( 'Products', 'lafu-lantern' ),
			'orders'   => __( 'Orders', 'lafu-lantern' ),
			'settings' => __( 'Settings', 'lafu-lantern' ),
		);
	}

	/**
	 * Whether the shop is ready to search and import.
	 *
	 * @return bool
	 */
	private static function ready() {
		return '' !== Lafu_Lantern_License::get_key() && '' !== Lafu_Lantern_Account::access_token();
	}

	/**
	 * Page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$view = self::view();
		echo '<div class="wrap lafu-ln-admin">';
		self::header( $view );
		self::notice();
		switch ( $view ) {
			case 'find':
				self::view_find();
				break;
			case 'products':
				self::view_products();
				break;
			case 'orders':
				self::view_orders();
				break;
			case 'settings':
				self::view_settings();
				break;
			default:
				self::view_home();
		}
		self::dialogs();
		echo '</div>';
	}

	/**
	 * Brand bar with the menu and today's requests.
	 *
	 * @param string $active Active view.
	 */
	private static function header( $active ) {
		?>
		<header class="lafu-ln-head">
			<a class="lafu-ln-brand" href="<?php echo esc_url( self::url() ); ?>">
				<img src="<?php echo esc_url( plugins_url( 'assets/lafu-logo.svg', LAFU_LANTERN_FILE ) ); ?>" alt="LAFU" width="74" height="22">
				<span class="lafu-ln-brand__name"><img src="<?php echo esc_url( plugins_url( 'assets/lantern-mark.svg', LAFU_LANTERN_FILE ) ); ?>" alt="" width="17" height="19"><?php esc_html_e( 'Lantern', 'lafu-lantern' ); ?></span>
			</a>
			<nav class="lafu-ln-nav" aria-label="<?php esc_attr_e( 'LAFU Lantern', 'lafu-lantern' ); ?>">
				<?php foreach ( self::views() as $key => $label ) : ?>
					<a href="<?php echo esc_url( self::url( $key ) ); ?>" class="<?php echo $active === $key ? 'is-active' : ''; ?>" <?php echo $active === $key ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php self::usage_chip(); ?>
		</header>
		<hr class="wp-header-end">
		<?php
	}

	/**
	 * Plan and today's usage in the header.
	 */
	private static function usage_chip() {
		if ( '' === Lafu_Lantern_License::get_key() ) {
			echo '<a class="lafu-ln-usage lafu-ln-usage--empty" href="' . esc_url( self::ORDER_URL . self::FREE_PLAN ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get a free key', 'lafu-lantern' ) . '</a>';
			return;
		}
		$usage = Lafu_Lantern_Api::usage();
		if ( empty( $usage['ok'] ) ) {
			echo '<span class="lafu-ln-usage lafu-ln-usage--warn">' . esc_html( isset( $usage['message'] ) ? (string) $usage['message'] : '' ) . '</span>';
			return;
		}
		$limit = max( 1, (int) $usage['plan']['requestsPerDay'] );
		$used  = (int) $usage['usedToday'];
		$pct   = min( 100, (int) round( $used / $limit * 100 ) );
		echo '<a class="lafu-ln-usage" href="' . esc_url( self::url( 'settings', array( 'section' => 'connection' ) ) ) . '">';
		echo '<span class="lafu-ln-usage__plan">' . esc_html( self::tier_label( (string) $usage['plan']['tier'] ) ) . '</span>';
		/* translators: 1: requests used today, 2: daily limit */
		echo '<span class="lafu-ln-usage__text">' . esc_html( sprintf( __( '%1$s / %2$s today', 'lafu-lantern' ), number_format_i18n( $used ), number_format_i18n( $limit ) ) ) . '</span>';
		echo '<span class="lafu-ln-usage__meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . esc_attr( (string) $pct ) . '" aria-label="' . esc_attr__( 'Requests used today', 'lafu-lantern' ) . '"><span style="width:' . esc_attr( (string) $pct ) . '%"></span></span>';
		echo '</a>';
	}

	/**
	 * Plan name.
	 *
	 * @param string $tier Tier.
	 * @return string
	 */
	public static function tier_label( $tier ) {
		$labels = array(
			'free'    => __( 'Free', 'lafu-lantern' ),
			'starter' => __( 'Starter', 'lafu-lantern' ),
			'growth'  => __( 'Growth', 'lafu-lantern' ),
			'pro'     => __( 'Pro', 'lafu-lantern' ),
			'agency'  => __( 'Agency', 'lafu-lantern' ),
		);
		return isset( $labels[ $tier ] ) ? $labels[ $tier ] : ucfirst( $tier );
	}

	/**
	 * Result notice after a form post or the AliExpress sign-in.
	 */
	private static function notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		$msg  = isset( $_GET['lantern_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['lantern_msg'] ) ) : '';
		$type = isset( $_GET['lantern_ok'] ) && '1' === $_GET['lantern_ok'] ? 'success' : 'error';
		if ( isset( $_GET['lantern_connect'] ) ) {
			$type = 'connected' === $_GET['lantern_connect'] ? 'success' : 'error';
			$msg  = 'connected' === $_GET['lantern_connect'] ? __( 'AliExpress is connected.', 'lafu-lantern' ) : __( 'AliExpress was not connected. Try again.', 'lafu-lantern' );
		}
		// phpcs:enable
		if ( '' !== $msg ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $type ), esc_html( $msg ) );
		}
	}

	/**
	 * Back to a view with a message.
	 *
	 * @param string $section Settings section.
	 * @param bool   $ok      Success.
	 * @param string $msg     Message.
	 */
	private static function back( $section, $ok, $msg ) {
		wp_safe_redirect(
			self::url(
				'settings',
				array(
					'section'     => $section,
					'lantern_ok'  => $ok ? '1' : '0',
					'lantern_msg' => rawurlencode( $msg ),
				)
			)
		);
		exit;
	}

	/**
	 * Hidden fields for a form.
	 *
	 * @param string $action Action.
	 */
	private static function form_fields( $action ) {
		echo '<input type="hidden" name="action" value="lafu_lantern_' . esc_attr( $action ) . '">';
		wp_nonce_field( 'lafu_lantern_' . $action );
	}

	/**
	 * Start of a POST form to admin-post.php.
	 *
	 * @param string $action Action.
	 * @param string $css    CSS class.
	 */
	private static function form_open( $action, $css = 'lafu-ln-form' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="' . esc_attr( $css ) . '">';
		self::form_fields( $action );
	}

	/**
	 * Switch row.
	 *
	 * @param string $name    Field.
	 * @param bool   $checked On.
	 * @param string $label   Label.
	 * @param string $hint    Help line.
	 */
	private static function switch_row( $name, $checked, $label, $hint = '' ) {
		echo '<label class="lafu-ln-switch"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( $checked, true, false ) . '> <span>' . esc_html( $label );
		if ( '' !== $hint ) {
			echo '<small>' . esc_html( $hint ) . '</small>';
		}
		echo '</span></label>';
	}

	/**
	 * Choice row as a segmented control.
	 *
	 * @param string $name    Field.
	 * @param string $value   Current.
	 * @param string $legend  Legend.
	 * @param array  $choices value => label.
	 */
	private static function segment( $name, $value, $legend, array $choices ) {
		echo '<fieldset class="lafu-ln-segment"><legend>' . esc_html( $legend ) . '</legend>';
		foreach ( $choices as $k => $label ) {
			echo '<label><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $k ) . '" ' . checked( (string) $value, (string) $k, false ) . '><span>' . esc_html( $label ) . '</span></label>';
		}
		echo '</fieldset>';
	}

	/* ---------------------------------------------------------------- Home */

	/**
	 * Home: setup steps until ready, then key numbers, what needs doing and recent changes.
	 */
	private static function view_home() {
		self::requirements_panel();
		$has_key  = '' !== Lafu_Lantern_License::get_key();
		$has_ae   = '' !== Lafu_Lantern_Account::access_token();
		$priced   = (bool) get_option( Lafu_Lantern_Pricing::OPTION );
		$imported = self::count_imported();
		if ( ! $has_key || ! $has_ae || ! $imported ) {
			$steps = array(
				array(
					'done'  => $has_key,
					'title' => __( 'Add your licence key', 'lafu-lantern' ),
					'text'  => __( 'The free plan has every feature and 300 AliExpress requests a day.', 'lafu-lantern' ),
					'html'  => $has_key ? '' : '<button type="button" class="lafu-ln-btn" data-lafu-ln-open="key">' . esc_html__( 'Add key', 'lafu-lantern' ) . '</button> <a class="lafu-ln-btn lafu-ln-btn--ghost" href="' . esc_url( self::ORDER_URL . self::FREE_PLAN ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get a free key', 'lafu-lantern' ) . '</a>',
				),
				array(
					'done'    => $has_ae,
					'title'   => __( 'Connect your AliExpress account', 'lafu-lantern' ),
					'text'    => __( 'Sign in once. Orders go to AliExpress with your own account, and you pay them there.', 'lafu-lantern' ),
					'html'    => '',
					'connect' => ! $has_ae && $has_key,
				),
				array(
					'done'  => $priced,
					'title' => __( 'Set your prices', 'lafu-lantern' ),
					'text'  => __( 'Pick your markup once. Every import and every sync uses it.', 'lafu-lantern' ),
					'html'  => '<a class="lafu-ln-btn lafu-ln-btn--ghost" href="' . esc_url( self::url( 'settings', array( 'section' => 'pricing' ) ) ) . '">' . esc_html__( 'Open pricing', 'lafu-lantern' ) . '</a>',
				),
				array(
					'done'  => $imported > 0,
					'title' => __( 'Import your first product', 'lafu-lantern' ),
					'text'  => __( 'Search AliExpress or paste a product link. You see your price before you import.', 'lafu-lantern' ),
					'html'  => $has_key && $has_ae ? '<a class="lafu-ln-btn" href="' . esc_url( self::url( 'find' ) ) . '">' . esc_html__( 'Find products', 'lafu-lantern' ) . '</a>' : '',
				),
			);
			echo '<section class="lafu-ln-panel lafu-ln-setup"><p class="lafu-ln-eyebrow">' . esc_html__( 'Get started', 'lafu-lantern' ) . '</p><h1>' . esc_html__( 'Your AliExpress store in four steps', 'lafu-lantern' ) . '</h1><ol class="lafu-ln-steps">';
			foreach ( $steps as $i => $step ) {
				echo '<li class="lafu-ln-steps__item' . ( $step['done'] ? ' is-done' : '' ) . '"><span class="lafu-ln-steps__no" aria-hidden="true">' . ( $step['done'] ? '&#10003;' : esc_html( (string) ( $i + 1 ) ) ) . '</span><div><h2>' . esc_html( $step['title'] ) . ( $step['done'] ? ' <span class="screen-reader-text">' . esc_html__( '(done)', 'lafu-lantern' ) . '</span>' : '' ) . '</h2><p>' . esc_html( $step['text'] ) . '</p>';
				if ( '' !== $step['html'] ) {
					echo '<div class="lafu-ln-actions">' . wp_kses( $step['html'], self::action_tags() ) . '</div>';
				} elseif ( ! empty( $step['connect'] ) ) {
					echo '<div class="lafu-ln-actions">';
					self::connect_button();
					echo '</div>';
				}
				echo '</div></li>';
			}
			echo '</ol></section>';
			if ( ! $has_key || ! $has_ae ) {
				return;
			}
		}
		$counts = self::home_counts();
		?>
		<div class="lafu-ln-stats">
			<a class="lafu-ln-stat lafu-ln-stat--main" href="<?php echo esc_url( self::url( 'orders', array( 'state' => 'to_order' ) ) ); ?>">
				<span><?php esc_html_e( 'Orders to place', 'lafu-lantern' ); ?></span>
				<strong><?php echo esc_html( number_format_i18n( $counts['to_order'] ) ); ?></strong>
				<small><?php echo esc_html( Lafu_Lantern_Settings::get( 'auto_order' ) ? __( 'Auto-ordering is on', 'lafu-lantern' ) : __( 'Paid, waiting for you', 'lafu-lantern' ) ); ?></small>
			</a>
			<a class="lafu-ln-stat" href="<?php echo esc_url( self::url( 'orders', array( 'state' => 'unpaid_ae' ) ) ); ?>">
				<span><?php esc_html_e( 'Pay on AliExpress', 'lafu-lantern' ); ?></span>
				<strong><?php echo esc_html( number_format_i18n( $counts['unpaid_ae'] ) ); ?></strong>
				<small><?php esc_html_e( 'Placed, not paid yet', 'lafu-lantern' ); ?></small>
			</a>
			<a class="lafu-ln-stat" href="<?php echo esc_url( self::url( 'orders', array( 'state' => 'shipped' ) ) ); ?>">
				<span><?php esc_html_e( 'On the way', 'lafu-lantern' ); ?></span>
				<strong><?php echo esc_html( number_format_i18n( $counts['shipped'] ) ); ?></strong>
				<small><?php esc_html_e( 'Customers can follow them', 'lafu-lantern' ); ?></small>
			</a>
			<a class="lafu-ln-stat" href="<?php echo esc_url( self::url( 'products' ) ); ?>">
				<span><?php esc_html_e( 'Products', 'lafu-lantern' ); ?></span>
				<strong><?php echo esc_html( number_format_i18n( $imported ) ); ?></strong>
				<small><?php echo esc_html( self::sync_summary() ); ?></small>
			</a>
		</div>
		<div class="lafu-ln-grid">
			<section class="lafu-ln-panel">
				<h2><?php esc_html_e( 'Recent changes', 'lafu-lantern' ); ?></h2>
				<?php self::log_table( 8 ); ?>
				<p><button type="button" class="lafu-ln-btn lafu-ln-btn--ghost lafu-ln-btn--small" data-lafu-ln-open="log"><?php esc_html_e( 'Show all changes', 'lafu-lantern' ); ?></button></p>
			</section>
			<section class="lafu-ln-panel">
				<h2><?php esc_html_e( 'Quick start', 'lafu-lantern' ); ?></h2>
				<ul class="lafu-ln-links">
					<li><a href="<?php echo esc_url( self::url( 'find' ) ); ?>"><?php esc_html_e( 'Find products or paste an AliExpress link', 'lafu-lantern' ); ?></a></li>
					<li><a href="<?php echo esc_url( self::url( 'find', array( 'tab' => 'collections' ) ) ); ?>"><?php esc_html_e( 'Browse collections with EU stock (faster delivery, no customs)', 'lafu-lantern' ); ?></a></li>
					<li><a href="<?php echo esc_url( self::url( 'settings', array( 'section' => 'tracking' ) ) ); ?>"><?php esc_html_e( 'Tracking for your customers', 'lafu-lantern' ); ?></a></li>
					<li><a href="<?php echo esc_url( self::url( 'settings', array( 'section' => 'move' ) ) ); ?>"><?php esc_html_e( 'Move your products from AliNext or AliDropship', 'lafu-lantern' ); ?></a></li>
				</ul>
			</section>
		</div>
		<?php
	}

	/**
	 * What the shop needs for LAFU Lantern to work, by severity: problem or note.
	 *
	 * @return array[] each: level (problem|note), text.
	 */
	public static function requirements() {
		$out = array();
		if ( 0 !== strpos( home_url( '/' ), 'https://' ) ) {
			$out[] = array( 'problem', __( 'Your shop does not use HTTPS. Turn on SSL: AliExpress sign-in and payments need a secure address.', 'lafu-lantern' ) );
		}
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			$out[] = array( 'problem', __( 'Permalinks are set to "Plain". Choose another structure under Settings > Permalinks so the AliExpress sign-in can come back to your shop.', 'lafu-lantern' ) );
		}
		if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON && self::cron_overdue() ) {
			$out[] = array( 'note', __( 'WP-Cron is turned off. Make sure a real cron job runs wp-cron.php every few minutes, or syncing, tracking and connection renewal stop.', 'lafu-lantern' ) );
		}
		if ( defined( 'WC_VERSION' ) && version_compare( WC_VERSION, '8.5', '<' ) ) {
			/* translators: %s: WooCommerce version */
			$out[] = array( 'problem', sprintf( __( 'LAFU Lantern needs WooCommerce 8.5 or newer. This shop has %s.', 'lafu-lantern' ), WC_VERSION ) );
		}
		return $out;
	}

	/**
	 * Requirement problems at the top of Home (nothing when all is well).
	 */
	private static function requirements_panel() {
		$items = self::requirements();
		if ( ! $items ) {
			return;
		}
		echo '<section class="lafu-ln-panel lafu-ln-requirements"><h2>' . esc_html__( 'Check these first', 'lafu-lantern' ) . '</h2><ul>';
		foreach ( $items as $item ) {
			echo '<li class="is-' . esc_attr( $item[0] ) . '">' . esc_html( $item[1] ) . '</li>';
		}
		echo '</ul></section>';
	}

	/**
	 * Products with an AliExpress link.
	 *
	 * @return int
	 */
	private static function count_imported() {
		global $wpdb;
		$cached = wp_cache_get( 'lafu_lantern_imported', 'lafu-lantern' );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND p.post_type = 'product' AND p.post_status <> 'trash'", '_lantern_ae_id' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- one count, cached below.
		wp_cache_set( 'lafu_lantern_imported', $count, 'lafu-lantern', 5 * MINUTE_IN_SECONDS );
		return $count;
	}

	/**
	 * Which sync is on, in a few words.
	 *
	 * @return string
	 */
	private static function sync_summary() {
		$s = Lafu_Lantern_Sync::settings();
		if ( ! empty( $s['sync_stock'] ) && ! empty( $s['update_price'] ) ) {
			return __( 'Stock and prices in sync', 'lafu-lantern' );
		}
		if ( ! empty( $s['sync_stock'] ) ) {
			return __( 'Stock in sync, prices stay', 'lafu-lantern' );
		}
		if ( ! empty( $s['update_price'] ) ) {
			return __( 'Prices in sync, stock stays', 'lafu-lantern' );
		}
		return __( 'Sync is off', 'lafu-lantern' );
	}

	/**
	 * Whether a Lantern job is more than an hour late. With WP-Cron turned off, a shop that runs
	 * wp-cron.php from a real cron job keeps its jobs on time and needs no warning.
	 *
	 * @return bool
	 */
	private static function cron_overdue() {
		foreach ( array( Lafu_Lantern_Account::REFRESH_HOOK, Lafu_Lantern_Tracking::HOOK ) as $hook ) {
			$next = wp_next_scheduled( $hook );
			if ( $next && $next < time() - HOUR_IN_SECONDS ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Queue counts for the home screen (cached five minutes).
	 *
	 * @return array
	 */
	private static function home_counts() {
		$cached = get_transient( 'lafu_lantern_home_counts' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$counts = array_fill_keys( array_keys( Lafu_Lantern_Orders::queue_labels() ), 0 );
		$orders = wc_get_orders(
			array(
				'type'         => 'shop_order',
				'limit'        => 300,
				'date_created' => '>' . ( time() - Lafu_Lantern_Tracking::KEEP_DAYS * DAY_IN_SECONDS ),
			)
		);
		foreach ( $orders as $order ) {
			$state = Lafu_Lantern_Orders::queue_state( $order );
			if ( '' !== $state ) {
				++$counts[ $state ];
			}
		}
		$counts['to_order'] += $counts['failed'];
		set_transient( 'lafu_lantern_home_counts', $counts, 5 * MINUTE_IN_SECONDS );
		return $counts;
	}

	/**
	 * Change log rows.
	 *
	 * @param int $limit Rows.
	 */
	private static function log_table( $limit ) {
		$log = get_option( Lafu_Lantern_Sync::LOG_OPTION, array() );
		if ( ! $log ) {
			echo '<p class="lafu-ln-muted">' . esc_html__( 'Nothing yet. Price and stock changes from AliExpress show up here.', 'lafu-lantern' ) . '</p>';
			return;
		}
		$log = array_filter(
			array_slice( (array) $log, 0, $limit + 50 ),
			static function ( $row ) {
				return is_array( $row ) && isset( $row['product'] ) && get_post( (int) $row['product'] ); // Hide rows of deleted products.
			}
		);
		if ( ! $log ) {
			echo '<p class="lafu-ln-muted">' . esc_html__( 'Nothing yet. Price and stock changes from AliExpress show up here.', 'lafu-lantern' ) . '</p>';
			return;
		}
		// The table starts only after the filter: an empty, unclosed table here swallowed the dialogs after it.
		echo '<table class="lafu-ln-table"><caption class="screen-reader-text">' . esc_html__( 'Recent changes', 'lafu-lantern' ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'When', 'lafu-lantern' ) . '</th><th scope="col">' . esc_html__( 'Product', 'lafu-lantern' ) . '</th><th scope="col">' . esc_html__( 'Change', 'lafu-lantern' ) . '</th></tr></thead><tbody>';
		foreach ( array_slice( $log, 0, $limit ) as $row ) {
			echo '<tr><td class="lafu-ln-nowrap">' . esc_html( human_time_diff( (int) $row['at'] ) ) . '</td><td><a href="' . esc_url( (string) get_edit_post_link( (int) $row['product'] ) ) . '">' . esc_html( get_the_title( (int) $row['product'] ) ) . '</a></td><td>' . esc_html( (string) $row['text'] ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Print the "Connect AliExpress" form button.
	 *
	 * @param string $label Label.
	 */
	private static function connect_button( $label = '' ) {
		self::form_open( 'ae_connect', 'lafu-ln-inline-form' );
		echo '<button type="submit" class="lafu-ln-btn">' . esc_html( '' !== $label ? $label : __( 'Connect AliExpress', 'lafu-lantern' ) ) . '</button></form>';
	}

	/**
	 * Tags allowed in the setup steps' buttons and links.
	 *
	 * @return array
	 */
	private static function action_tags() {
		return array(
			'a'      => array(
				'class'  => true,
				'href'   => true,
				'target' => true,
				'rel'    => true,
			),
			'button' => array(
				'type'              => true,
				'class'             => true,
				'data-lafu-ln-open' => true,
			),
		);
	}

	/**
	 * Placeholder when the shop is not connected yet.
	 *
	 * @return bool True when the view should stop.
	 */
	private static function need_setup() {
		if ( self::ready() ) {
			return false;
		}
		echo '<section class="lafu-ln-panel lafu-ln-empty"><h2>' . esc_html__( 'Connect first', 'lafu-lantern' ) . '</h2><p>' . esc_html__( 'Add your licence key and connect your AliExpress account to search, import and order.', 'lafu-lantern' ) . '</p><p><a class="lafu-ln-btn" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Open the setup', 'lafu-lantern' ) . '</a></p></section>';
		return true;
	}

	/* ---------------------------------------------------------------- Find */

	/**
	 * Find products: keyword or link search, AliExpress collections, result cards, import preview.
	 */
	private static function view_find() {
		if ( self::need_setup() ) {
			return;
		}
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tab switch only.
		$tab = in_array( $tab, array( 'collections', 'stores' ), true ) ? $tab : 'search';
		?>
		<section class="lafu-ln-finder" data-lafu-ln-finder data-tab="<?php echo esc_attr( $tab ); ?>">
			<div class="lafu-ln-finder__tabs" role="tablist" aria-label="<?php esc_attr_e( 'How to find products', 'lafu-lantern' ); ?>">
				<button type="button" role="tab" class="lafu-ln-chip<?php echo 'search' === $tab ? ' is-active' : ''; ?>" aria-selected="<?php echo 'search' === $tab ? 'true' : 'false'; ?>" data-lafu-ln-tab="search"><?php esc_html_e( 'Search', 'lafu-lantern' ); ?></button>
				<button type="button" role="tab" class="lafu-ln-chip<?php echo 'collections' === $tab ? ' is-active' : ''; ?>" aria-selected="<?php echo 'collections' === $tab ? 'true' : 'false'; ?>" data-lafu-ln-tab="collections"><?php esc_html_e( 'Collections', 'lafu-lantern' ); ?></button>
				<button type="button" role="tab" class="lafu-ln-chip<?php echo 'stores' === $tab ? ' is-active' : ''; ?>" aria-selected="<?php echo 'stores' === $tab ? 'true' : 'false'; ?>" data-lafu-ln-tab="stores"><?php esc_html_e( 'Stores', 'lafu-lantern' ); ?></button>
			</div>
			<form class="lafu-ln-searchbar" role="search" data-lafu-ln-search <?php echo 'search' === $tab ? '' : 'hidden'; ?>>
				<label class="screen-reader-text" for="lafu-ln-q"><?php esc_html_e( 'Search AliExpress or paste a product link', 'lafu-lantern' ); ?></label>
				<input type="search" id="lafu-ln-q" name="keyword" required placeholder="<?php esc_attr_e( 'Search AliExpress or paste a product link', 'lafu-lantern' ); ?>">
				<label class="screen-reader-text" for="lafu-ln-cat"><?php esc_html_e( 'Category', 'lafu-lantern' ); ?></label>
				<select id="lafu-ln-cat" name="categoryId" data-lafu-ln-categories><option value=""><?php esc_html_e( 'All categories', 'lafu-lantern' ); ?></option></select>
				<label class="screen-reader-text" for="lafu-ln-sort"><?php esc_html_e( 'Order', 'lafu-lantern' ); ?></label>
				<select id="lafu-ln-sort" name="sort">
					<option value=""><?php esc_html_e( 'Best match', 'lafu-lantern' ); ?></option>
					<option value="orders"><?php esc_html_e( 'Most ordered', 'lafu-lantern' ); ?></option>
					<option value="price_asc"><?php esc_html_e( 'Price, low to high', 'lafu-lantern' ); ?></option>
					<option value="price_desc"><?php esc_html_e( 'Price, high to low', 'lafu-lantern' ); ?></option>
				</select>
				<button type="submit" class="lafu-ln-btn"><?php esc_html_e( 'Search', 'lafu-lantern' ); ?></button>
			</form>
			<div class="lafu-ln-collections" data-lafu-ln-collections <?php echo 'collections' === $tab ? '' : 'hidden'; ?>>
				<p class="lafu-ln-hint"><?php esc_html_e( 'Ready-made AliExpress collections. Local stock ships from a warehouse in that country: faster, and no customs inside the EU.', 'lafu-lantern' ); ?></p>
				<div class="lafu-ln-chips" data-lafu-ln-feeds><span class="lafu-ln-muted"><?php esc_html_e( 'Loading collections…', 'lafu-lantern' ); ?></span></div>
			</div>
			<form class="lafu-ln-stores" data-lafu-ln-stores <?php echo 'stores' === $tab ? '' : 'hidden'; ?>>
				<div class="lafu-ln-searchbar">
					<label class="screen-reader-text" for="lafu-ln-store"><?php esc_html_e( 'Store name, ID or link', 'lafu-lantern' ); ?></label>
					<input type="search" id="lafu-ln-store" name="store" list="lafu-ln-store-list" autocomplete="off" placeholder="<?php esc_attr_e( 'Store name, ID or link', 'lafu-lantern' ); ?>">
					<datalist id="lafu-ln-store-list" data-lafu-ln-store-list></datalist>
				</div>
				<div class="lafu-ln-storecard" data-lafu-ln-storecard hidden></div>
				<label class="lafu-ln-field"><span><?php esc_html_e( 'Products of the store', 'lafu-lantern' ); ?> <i><?php esc_html_e( 'AliExpress does not let apps list a store\'s products. Open the store with the Lantern browser extension and press "Import this store", or paste product links or IDs here, one per line.', 'lafu-lantern' ); ?></i></span>
					<textarea name="ids" rows="5" placeholder="https://www.aliexpress.com/item/1005006872487804.html"></textarea></label>
				<p><button type="submit" class="lafu-ln-btn"><?php esc_html_e( 'Import all', 'lafu-lantern' ); ?></button></p>
			</form>
			<section class="lafu-ln-job" data-lafu-ln-job hidden aria-live="polite"></section>
			<div class="lafu-ln-resultbar">
				<p class="lafu-ln-resultbar__status" role="status" aria-live="polite" data-lafu-ln-status></p>
				<button type="button" class="lafu-ln-btn lafu-ln-btn--ghost" data-lafu-ln-importall hidden><?php esc_html_e( 'Import all', 'lafu-lantern' ); ?></button>
				<div class="lafu-ln-view" role="group" aria-label="<?php esc_attr_e( 'Layout', 'lafu-lantern' ); ?>">
					<button type="button" class="lafu-ln-iconbtn is-active" data-lafu-ln-layout="grid" aria-pressed="true" title="<?php esc_attr_e( 'Grid', 'lafu-lantern' ); ?>"><span class="dashicons dashicons-grid-view" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'Grid', 'lafu-lantern' ); ?></span></button>
					<button type="button" class="lafu-ln-iconbtn" data-lafu-ln-layout="list" aria-pressed="false" title="<?php esc_attr_e( 'List', 'lafu-lantern' ); ?>"><span class="dashicons dashicons-list-view" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'List', 'lafu-lantern' ); ?></span></button>
				</div>
			</div>
			<ul class="lafu-ln-cards is-grid" data-lafu-ln-results aria-label="<?php esc_attr_e( 'Products', 'lafu-lantern' ); ?>"></ul>
			<div class="lafu-ln-pager" data-lafu-ln-pager></div>
			<div class="lafu-ln-bulkbar" data-lafu-ln-bulkbar hidden>
				<span data-lafu-ln-bulkcount></span>
				<button type="button" class="lafu-ln-btn" data-lafu-ln-bulkimport><?php esc_html_e( 'Import selected', 'lafu-lantern' ); ?></button>
				<button type="button" class="lafu-ln-btn lafu-ln-btn--ghost" data-lafu-ln-bulkclear><?php esc_html_e( 'Clear', 'lafu-lantern' ); ?></button>
			</div>
		</section>
		<?php
	}

	/* ---------------------------------------------------------------- Products */

	/**
	 * Imported products as cards with sync switches.
	 */
	private static function view_products() {
		?>
		<div class="lafu-ln-titlebar">
			<h1><?php esc_html_e( 'Products from AliExpress', 'lafu-lantern' ); ?></h1>
			<div class="lafu-ln-titlebar__actions">
				<button type="button" class="lafu-ln-btn lafu-ln-btn--ghost" data-lafu-ln-open="log"><?php esc_html_e( 'Change log', 'lafu-lantern' ); ?></button>
				<button type="button" class="lafu-ln-btn lafu-ln-btn--ghost" data-lafu-ln-syncbatch><?php esc_html_e( 'Sync a batch now', 'lafu-lantern' ); ?></button>
				<a class="lafu-ln-btn" href="<?php echo esc_url( self::url( 'find' ) ); ?>"><?php esc_html_e( 'Find products', 'lafu-lantern' ); ?></a>
			</div>
		</div>
		<section data-lafu-ln-products>
			<div class="lafu-ln-toolbar">
				<div class="lafu-ln-chips" role="group" aria-label="<?php esc_attr_e( 'Show', 'lafu-lantern' ); ?>">
					<button type="button" class="lafu-ln-chip is-active" data-filter="" aria-pressed="true"><?php esc_html_e( 'All', 'lafu-lantern' ); ?></button>
					<button type="button" class="lafu-ln-chip" data-filter="draft" aria-pressed="false"><?php esc_html_e( 'Drafts', 'lafu-lantern' ); ?></button>
					<button type="button" class="lafu-ln-chip" data-filter="out" aria-pressed="false"><?php esc_html_e( 'Out of stock', 'lafu-lantern' ); ?></button>
					<button type="button" class="lafu-ln-chip" data-filter="paused" aria-pressed="false"><?php esc_html_e( 'Sync paused', 'lafu-lantern' ); ?></button>
				</div>
				<form class="lafu-ln-minisearch" role="search" data-lafu-ln-psearch>
					<label class="screen-reader-text" for="lafu-ln-pq"><?php esc_html_e( 'Search products', 'lafu-lantern' ); ?></label>
					<input type="search" id="lafu-ln-pq" name="q" placeholder="<?php esc_attr_e( 'Search products', 'lafu-lantern' ); ?>">
				</form>
			</div>
			<p class="lafu-ln-resultbar__status" role="status" aria-live="polite" data-lafu-ln-status></p>
			<ul class="lafu-ln-cards is-grid" data-lafu-ln-plist aria-label="<?php esc_attr_e( 'Products', 'lafu-lantern' ); ?>"></ul>
			<div class="lafu-ln-pager" data-lafu-ln-pager></div>
		</section>
		<?php
	}

	/* ---------------------------------------------------------------- Orders */

	/**
	 * Orders with AliExpress items, by what they need next.
	 */
	private static function view_orders() {
		$state = isset( $_GET['state'] ) ? sanitize_key( wp_unslash( $_GET['state'] ) ) : 'to_order'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- filter only.
		?>
		<div class="lafu-ln-titlebar">
			<h1><?php esc_html_e( 'AliExpress orders', 'lafu-lantern' ); ?></h1>
			<div class="lafu-ln-titlebar__actions">
				<a class="lafu-ln-btn lafu-ln-btn--ghost" href="<?php echo esc_url( Lafu_Lantern_Orders::PAY_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Your AliExpress orders', 'lafu-lantern' ); ?></a>
				<a class="lafu-ln-btn lafu-ln-btn--ghost" href="<?php echo esc_url( self::url( 'settings', array( 'section' => 'orders' ) ) ); ?>"><?php esc_html_e( 'Order settings', 'lafu-lantern' ); ?></a>
			</div>
		</div>
		<section data-lafu-ln-orders data-state="<?php echo esc_attr( $state ); ?>">
			<div class="lafu-ln-chips" role="group" aria-label="<?php esc_attr_e( 'Show', 'lafu-lantern' ); ?>" data-lafu-ln-ostates></div>
			<p class="lafu-ln-resultbar__status" role="status" aria-live="polite" data-lafu-ln-status></p>
			<div class="lafu-ln-panel lafu-ln-panel--table">
				<table class="lafu-ln-table lafu-ln-otable">
					<caption class="screen-reader-text"><?php esc_html_e( 'Orders', 'lafu-lantern' ); ?></caption>
					<thead><tr>
						<th scope="col"><?php esc_html_e( 'Order', 'lafu-lantern' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Customer', 'lafu-lantern' ); ?></th>
						<th scope="col"><?php esc_html_e( 'AliExpress items', 'lafu-lantern' ); ?></th>
						<th scope="col"><?php esc_html_e( 'AliExpress', 'lafu-lantern' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'Total', 'lafu-lantern' ); ?></th>
						<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'lafu-lantern' ); ?></span></th>
					</tr></thead>
					<tbody data-lafu-ln-olist></tbody>
				</table>
			</div>
		</section>
		<?php
	}

	/* ---------------------------------------------------------------- Settings */

	/**
	 * Settings sections.
	 *
	 * @return array
	 */
	private static function sections() {
		return array(
			'connection' => __( 'Connection', 'lafu-lantern' ),
			'pricing'    => __( 'Pricing', 'lafu-lantern' ),
			'import'     => __( 'Import', 'lafu-lantern' ),
			'attributes' => __( 'Attributes', 'lafu-lantern' ),
			'sync'       => __( 'Sync', 'lafu-lantern' ),
			'orders'     => __( 'Orders', 'lafu-lantern' ),
			'tracking'   => __( 'Tracking', 'lafu-lantern' ),
			'storefront' => __( 'Storefront', 'lafu-lantern' ),
			'move'       => __( 'Move from another plugin', 'lafu-lantern' ),
		);
	}

	/**
	 * Settings with a side menu.
	 */
	private static function view_settings() {
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : 'connection'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- section switch only.
		if ( ! array_key_exists( $section, self::sections() ) ) {
			$section = 'connection';
		}
		echo '<div class="lafu-ln-settings"><nav class="lafu-ln-side" aria-label="' . esc_attr__( 'Settings', 'lafu-lantern' ) . '"><ul>';
		foreach ( self::sections() as $key => $label ) {
			echo '<li><a href="' . esc_url( self::url( 'settings', array( 'section' => $key ) ) ) . '" class="' . ( $section === $key ? 'is-active' : '' ) . '"' . ( $section === $key ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a></li>';
		}
		echo '</ul></nav><div class="lafu-ln-settings__body">';
		call_user_func( array( __CLASS__, 'section_' . $section ) );
		echo '</div></div>';
	}

	/**
	 * Save bar at the end of a settings form.
	 *
	 * @param string $label Button label.
	 */
	private static function savebar( $label = '' ) {
		echo '<div class="lafu-ln-savebar"><button type="submit" class="lafu-ln-btn">' . esc_html( '' !== $label ? $label : __( 'Save changes', 'lafu-lantern' ) ) . '</button></div>';
	}

	/**
	 * Connection: licence and AliExpress account. Keys are only typed in dialogs.
	 */
	private static function section_connection() {
		$key   = Lafu_Lantern_License::get_key();
		$token = Lafu_Lantern_Account::token();
		$days  = Lafu_Lantern_Account::days_left();
		$usage = '' !== $key ? Lafu_Lantern_Api::usage() : array();
		?>
		<section class="lafu-ln-panel">
			<h2><?php esc_html_e( 'Licence', 'lafu-lantern' ); ?></h2>
			<?php if ( '' === $key ) : ?>
				<p><?php esc_html_e( 'Every plan has every feature. The free plan gives 300 AliExpress requests a day for one shop.', 'lafu-lantern' ); ?></p>
				<div class="lafu-ln-actions">
					<button type="button" class="lafu-ln-btn" data-lafu-ln-open="key"><?php esc_html_e( 'Add licence key', 'lafu-lantern' ); ?></button>
					<a class="lafu-ln-btn lafu-ln-btn--ghost" href="<?php echo esc_url( self::ORDER_URL . self::FREE_PLAN ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get a free key', 'lafu-lantern' ); ?></a>
				</div>
			<?php else : ?>
				<dl class="lafu-ln-facts">
					<div><dt><?php esc_html_e( 'Key', 'lafu-lantern' ); ?></dt><dd><code><?php echo esc_html( Lafu_Lantern_License::masked_key() ); ?></code></dd></div>
					<?php if ( ! empty( $usage['ok'] ) ) : ?>
						<div><dt><?php esc_html_e( 'Plan', 'lafu-lantern' ); ?></dt><dd><?php echo esc_html( self::tier_label( (string) $usage['plan']['tier'] ) ); ?></dd></div>
						<div><dt><?php esc_html_e( 'Requests a day', 'lafu-lantern' ); ?></dt><dd><?php echo esc_html( number_format_i18n( (int) $usage['plan']['requestsPerDay'] ) ); ?></dd></div>
						<div><dt><?php esc_html_e( 'Shops', 'lafu-lantern' ); ?></dt><dd><?php echo esc_html( sprintf( '%1$d / %2$d', (int) $usage['plan']['shopsInUse'], (int) $usage['plan']['shops'] ) ); ?></dd></div>
						<?php if ( ! empty( $usage['expiresAt'] ) ) : ?>
							<div><dt><?php esc_html_e( 'Renews', 'lafu-lantern' ); ?></dt><dd><?php echo esc_html( wp_date( get_option( 'date_format' ), strtotime( (string) $usage['expiresAt'] ) ) ); ?></dd></div>
						<?php endif; ?>
					<?php elseif ( isset( $usage['message'] ) ) : ?>
						<div><dt><?php esc_html_e( 'Status', 'lafu-lantern' ); ?></dt><dd><?php echo esc_html( (string) $usage['message'] ); ?></dd></div>
					<?php endif; ?>
				</dl>
				<div class="lafu-ln-actions">
					<a class="lafu-ln-btn" href="<?php echo esc_url( self::PRODUCT_URL . '#plans' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Plans and upgrades', 'lafu-lantern' ); ?></a>
					<button type="button" class="lafu-ln-btn lafu-ln-btn--ghost" data-lafu-ln-open="key"><?php esc_html_e( 'Change key', 'lafu-lantern' ); ?></button>
					<?php self::form_open( 'license_remove', 'lafu-ln-inline-form' ); ?>
						<button type="submit" class="lafu-ln-btn lafu-ln-btn--ghost" data-lafu-ln-confirm="<?php esc_attr_e( 'Remove the licence from this shop? Searching, syncing and ordering stop until you add a key again.', 'lafu-lantern' ); ?>"><?php esc_html_e( 'Remove from this shop', 'lafu-lantern' ); ?></button>
					</form>
				</div>
			<?php endif; ?>
		</section>
		<section class="lafu-ln-panel">
			<h2><?php esc_html_e( 'Your AliExpress account', 'lafu-lantern' ); ?></h2>
			<p><?php esc_html_e( 'Orders are placed with your own AliExpress account, and you pay them there as usual. Use the account that has the AliExpress Dropshipping Center.', 'lafu-lantern' ); ?></p>
			<?php if ( ! empty( $token['accessToken'] ) ) : ?>
				<p class="lafu-ln-connected">
					<span class="lafu-ln-pill lafu-ln-pill--<?php echo null !== $days && $days >= 0 ? 'delivered' : 'failed'; ?>"><?php echo esc_html( null !== $days && $days >= 0 ? __( 'Connected', 'lafu-lantern' ) : __( 'Expired', 'lafu-lantern' ) ); ?></span>
					<?php
					if ( null !== $days && $days >= 0 ) {
						/* translators: 1: account, 2: days */
						echo esc_html( sprintf( __( '%1$s · renews by itself, %2$d days left if renewal fails', 'lafu-lantern' ), '' !== (string) ( isset( $token['account'] ) ? $token['account'] : '' ) ? (string) $token['account'] : __( 'your account', 'lafu-lantern' ), $days ) );
					}
					?>
				</p>
			<?php endif; ?>
			<div class="lafu-ln-actions">
				<?php
				if ( '' !== $key ) {
					self::connect_button( empty( $token['accessToken'] ) ? __( 'Connect AliExpress', 'lafu-lantern' ) : __( 'Connect again', 'lafu-lantern' ) );
				}
				?>
				<button type="button" class="lafu-ln-btn lafu-ln-btn--ghost" data-lafu-ln-open="token" <?php disabled( '' === $key ); ?>><?php esc_html_e( 'Paste a token instead', 'lafu-lantern' ); ?></button>
				<?php if ( ! empty( $token['accessToken'] ) ) : ?>
					<?php self::form_open( 'ae_disconnect', 'lafu-ln-inline-form' ); ?>
						<button type="submit" class="lafu-ln-btn lafu-ln-btn--ghost" data-lafu-ln-confirm="<?php esc_attr_e( 'Disconnect AliExpress? Syncing and ordering stop until you connect again.', 'lafu-lantern' ); ?>"><?php esc_html_e( 'Disconnect', 'lafu-lantern' ); ?></button>
					</form>
				<?php endif; ?>
			</div>
		</section>
		<?php
		self::extension_card();
	}

	/**
	 * Chrome extension: create the connection code (shown once in a dialog) or turn it off.
	 */
	private static function extension_card() {
		$state = Lafu_Lantern_Extension::state();
		$code  = Lafu_Lantern_Extension::take_shown_code();
		?>
		<section class="lafu-ln-panel">
			<h2><?php esc_html_e( 'Chrome extension', 'lafu-lantern' ); ?></h2>
			<p><?php esc_html_e( 'With the LAFU Lantern for AliExpress extension you see your own price on AliExpress, and import a product to this shop from the page you are on. Connect it with a code from here.', 'lafu-lantern' ); ?></p>
			<?php if ( ! empty( $state['hash'] ) ) : ?>
				<p class="lafu-ln-connected"><span class="lafu-ln-pill lafu-ln-pill--delivered"><?php esc_html_e( 'Connected', 'lafu-lantern' ); ?></span>
				<?php
				echo esc_html(
					! empty( $state['last'] )
						/* translators: %s: time ago, e.g. "5 minutes" */
						? sprintf( __( 'last used %s ago', 'lafu-lantern' ), human_time_diff( (int) $state['last'] ) )
						: __( 'not used yet', 'lafu-lantern' )
				);
				?>
				</p>
			<?php endif; ?>
			<div class="lafu-ln-actions">
				<?php self::form_open( 'ext_code', 'lafu-ln-inline-form' ); ?>
					<button type="submit" class="lafu-ln-btn" <?php echo ! empty( $state['hash'] ) ? 'data-lafu-ln-confirm="' . esc_attr__( 'Create a new code? The extension stops working with the old one until you paste the new code.', 'lafu-lantern' ) . '"' : ''; ?>><?php echo esc_html( empty( $state['hash'] ) ? __( 'Create a connection code', 'lafu-lantern' ) : __( 'Create a new code', 'lafu-lantern' ) ); ?></button>
				</form>
				<?php if ( ! empty( $state['hash'] ) ) : ?>
					<?php self::form_open( 'ext_off', 'lafu-ln-inline-form' ); ?>
						<button type="submit" class="lafu-ln-btn lafu-ln-btn--ghost" data-lafu-ln-confirm="<?php esc_attr_e( 'Disconnect the Chrome extension from this shop?', 'lafu-lantern' ); ?>"><?php esc_html_e( 'Disconnect the extension', 'lafu-lantern' ); ?></button>
					</form>
				<?php endif; ?>
			</div>
		</section>
		<?php if ( '' !== $code ) : ?>
			<dialog class="lafu-ln-modal lafu-ln-modal--small" data-lafu-ln-dialog="extcode" data-lafu-ln-autoopen aria-labelledby="lafu-ln-ext-title">
				<div class="lafu-ln-modal__head"><h2 id="lafu-ln-ext-title"><?php esc_html_e( 'Connection code', 'lafu-lantern' ); ?></h2><button type="button" class="lafu-ln-modal__close" data-lafu-ln-close aria-label="<?php esc_attr_e( 'Close', 'lafu-lantern' ); ?>">&times;</button></div>
				<div class="lafu-ln-modal__body lafu-ln-form">
					<p><?php esc_html_e( 'Copy this code and paste it in the extension under Your shops > Add a shop. It is shown only now; you can always create a new one.', 'lafu-lantern' ); ?></p>
					<label class="lafu-ln-field"><span><?php esc_html_e( 'Code', 'lafu-lantern' ); ?></span><textarea readonly rows="4" class="lafu-ln-code" data-lafu-ln-copysrc><?php echo esc_textarea( $code ); ?></textarea></label>
					<div class="lafu-ln-actions"><button type="button" class="lafu-ln-btn" data-lafu-ln-copy><?php esc_html_e( 'Copy code', 'lafu-lantern' ); ?></button><button type="button" class="lafu-ln-btn lafu-ln-btn--ghost" data-lafu-ln-close><?php esc_html_e( 'Done', 'lafu-lantern' ); ?></button></div>
					<p class="lafu-ln-muted" role="status" aria-live="polite" data-lafu-ln-copied></p>
				</div>
			</dialog>
		<?php endif; ?>
		<?php
	}

	/**
	 * Pricing rules.
	 */
	private static function section_pricing() {
		$s     = Lafu_Lantern_Pricing::settings();
		$cur   = get_woocommerce_currency_symbol();
		$rules = array_merge(
			(array) $s['rules'],
			array(
				array(
					'from'  => '',
					'to'    => '',
					'type'  => 'multiply',
					'value' => '',
				),
			)
		);
		$types = array(
			'multiply' => __( 'Multiply by', 'lafu-lantern' ),
			/* translators: %s: currency symbol */
			'add'      => sprintf( __( 'Add (%s)', 'lafu-lantern' ), $cur ),
			/* translators: %s: currency symbol */
			'fixed'    => sprintf( __( 'Fixed price (%s)', 'lafu-lantern' ), $cur ),
		);
		self::form_open( 'pricing', 'lafu-ln-panel lafu-ln-form' );
		?>
			<h2><?php esc_html_e( 'How your prices are made', 'lafu-lantern' ); ?></h2>
			<p class="lafu-ln-hint"><?php esc_html_e( 'Cost = AliExpress price + cheapest shipping (when included) + EU customs duty per item from outside the EU (when included). The first rule whose range holds the cost sets the price; otherwise the default rule.', 'lafu-lantern' ); ?></p>
			<div class="lafu-ln-row">
				<label class="lafu-ln-field"><span><?php esc_html_e( 'Default rule', 'lafu-lantern' ); ?></span>
					<select name="default_type">
						<option value="multiply" <?php selected( $s['default_type'], 'multiply' ); ?>><?php esc_html_e( 'Multiply by', 'lafu-lantern' ); ?></option>
						<option value="add" <?php selected( $s['default_type'], 'add' ); ?>><?php echo esc_html( $types['add'] ); ?></option>
					</select></label>
				<label class="lafu-ln-field"><span><?php esc_html_e( 'Value', 'lafu-lantern' ); ?></span><input type="number" step="0.01" min="0.01" name="default_value" value="<?php echo esc_attr( (string) $s['default_value'] ); ?>"></label>
			</div>
			<table class="lafu-ln-table lafu-ln-rules">
				<caption><?php esc_html_e( 'Price ranges (optional)', 'lafu-lantern' ); ?></caption>
				<thead><tr>
					<?php /* translators: %s: currency symbol */ ?>
					<th scope="col"><?php echo esc_html( sprintf( __( 'Cost from (%s)', 'lafu-lantern' ), $cur ) ); ?></th>
					<?php /* translators: %s: currency symbol */ ?>
					<th scope="col"><?php echo esc_html( sprintf( __( 'to (%s, empty = no limit)', 'lafu-lantern' ), $cur ) ); ?></th>
					<th scope="col"><?php esc_html_e( 'Rule', 'lafu-lantern' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Value', 'lafu-lantern' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $rules as $i => $r ) : ?>
					<tr>
						<td><input type="number" step="0.01" min="0" name="rule_from[<?php echo (int) $i; ?>]" value="<?php echo esc_attr( (string) $r['from'] ); ?>" aria-label="<?php esc_attr_e( 'From', 'lafu-lantern' ); ?>"></td>
						<td><input type="number" step="0.01" min="0" name="rule_to[<?php echo (int) $i; ?>]" value="<?php echo esc_attr( $r['to'] ? (string) $r['to'] : '' ); ?>" aria-label="<?php esc_attr_e( 'To', 'lafu-lantern' ); ?>"></td>
						<td><select name="rule_type[<?php echo (int) $i; ?>]" aria-label="<?php esc_attr_e( 'Rule', 'lafu-lantern' ); ?>">
							<?php foreach ( $types as $k => $label ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $r['type'], $k ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select></td>
						<td><input type="number" step="0.01" min="0" name="rule_value[<?php echo (int) $i; ?>]" value="<?php echo esc_attr( (string) $r['value'] ); ?>" aria-label="<?php esc_attr_e( 'Value', 'lafu-lantern' ); ?>"></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p class="lafu-ln-muted"><?php esc_html_e( 'Save to get another empty row. Leave a row empty to remove it.', 'lafu-lantern' ); ?></p>
			<div class="lafu-ln-row">
				<label class="lafu-ln-field"><span><?php esc_html_e( 'Round up to', 'lafu-lantern' ); ?></span>
					<select name="rounding">
						<?php
						foreach ( array(
							'90'   => 'x.90',
							'95'   => 'x.95',
							'99'   => 'x.99',
							'00'   => 'x.00',
							'none' => __( 'No rounding', 'lafu-lantern' ),
						) as $k => $label ) :
							?>
							<option value="<?php echo esc_attr( (string) $k ); ?>" <?php selected( (string) $s['rounding'], (string) $k ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select></label>
				<label class="lafu-ln-field"><span><?php esc_html_e( 'Compare-at price factor', 'lafu-lantern' ); ?> <i><?php esc_html_e( '0 = off, 1.3 = shows a 30 % higher "was" price', 'lafu-lantern' ); ?></i></span>
					<input type="number" step="0.01" min="0" name="compare_factor" value="<?php echo esc_attr( (string) $s['compare_factor'] ); ?>"></label>
				<label class="lafu-ln-field"><span><?php esc_html_e( 'Most customers are in', 'lafu-lantern' ); ?> <i><?php esc_html_e( 'shipping is priced to this country', 'lafu-lantern' ); ?></i></span>
					<select name="ship_to">
						<?php foreach ( WC()->countries->get_countries() as $code => $name ) : ?>
							<option value="<?php echo esc_attr( $code ); ?>" <?php selected( (string) $s['ship_to'], (string) $code ); ?>><?php echo esc_html( $name ); ?></option>
						<?php endforeach; ?>
					</select></label>
			</div>
			<?php
			self::switch_row( 'include_shipping', ! empty( $s['include_shipping'] ), __( 'Include the cheapest AliExpress shipping in the cost', 'lafu-lantern' ) );
			echo '<label class="lafu-ln-field"><span>' . esc_html__( 'Shipping when AliExpress gives none', 'lafu-lantern' ) . ' <i>' . esc_html__( 'Lantern checks each product\'s real shipping once a week, with the method your orders use. This fee is used only until then, e.g. 2.99', 'lafu-lantern' ) . '</i></span><input type="number" step="0.01" min="0" max="100" name="default_shipping" value="' . esc_attr( (string) $s['default_shipping'] ) . '"></label>';
			self::switch_row( 'vat', ! empty( $s['vat'] ), __( 'Include the VAT AliExpress charges you', 'lafu-lantern' ), __( 'AliExpress adds VAT for EU addresses at checkout; your shop VAT comes on top of your price.', 'lafu-lantern' ) );
			self::switch_row( 'duty', ! empty( $s['duty'] ), __( 'Include the EU customs duty on items from outside the EU', 'lafu-lantern' ), __( '3 € per item from 1 July 2026. Leave on when you sell in the EU.', 'lafu-lantern' ) );
			self::savebar( __( 'Save pricing', 'lafu-lantern' ) );
			?>
		</form>
		<?php
		self::reprice_panel();
	}

	/**
	 * Apply to all products: preview what the pricing would change, then apply it at once.
	 */
	private static function reprice_panel() {
		$job   = Lafu_Lantern_Reprice::status();
		$held  = count( Lafu_Lantern_Sync::held_ids() );
		$limit = (int) Lafu_Lantern_Sync::settings()['max_jump'];
		echo '<section class="lafu-ln-panel lafu-ln-reprice" data-lafu-ln-reprice data-running="' . esc_attr( 'running' === $job['status'] ? '1' : '' ) . '" data-limit="' . esc_attr( (string) $limit ) . '" aria-labelledby="lafu-ln-reprice-title">';
		echo '<h2 id="lafu-ln-reprice-title">' . esc_html__( 'Apply to all products', 'lafu-lantern' ) . '</h2>';
		echo '<p class="lafu-ln-hint">' . esc_html__( 'Saved pricing reaches your products on the hourly sync. See first what the pricing above would change, then apply it to every product at once. Products with a locked price never change.', 'lafu-lantern' ) . '</p>';
		if ( $held ) {
			/* translators: %d: number of prices */
			echo '<p class="lafu-ln-reprice__held">' . esc_html( sprintf( _n( '%d price is held because it would change more than your limit.', '%d prices are held because they would change more than your limit.', $held, 'lafu-lantern' ), $held ) ) . '</p>';
		}
		echo '<p><button type="button" class="lafu-ln-btn lafu-ln-btn--ghost" data-lafu-ln-reprice-preview>' . esc_html__( 'Preview changes', 'lafu-lantern' ) . '</button></p>';
		echo '<div data-lafu-ln-reprice-out aria-live="polite"></div>';
		echo '<div class="lafu-ln-reprice__go" data-lafu-ln-reprice-go hidden>';
		if ( $limit > 0 ) {
			/* translators: %d: percent */
			echo '<label class="lafu-ln-check"><input type="checkbox" data-lafu-ln-reprice-hold checked> ' . esc_html( sprintf( __( 'Hold prices that would change more than %d %% for my review', 'lafu-lantern' ), $limit ) ) . '</label>';
		}
		echo '<p><button type="button" class="lafu-ln-btn" data-lafu-ln-reprice-start>' . esc_html__( 'Save and apply to all products', 'lafu-lantern' ) . '</button></p>';
		echo '</div>';
		echo '<div class="lafu-ln-reprice__job" data-lafu-ln-reprice-job hidden><progress max="100" value="0"></progress> <span role="status"></span> <button type="button" class="lafu-ln-btn lafu-ln-btn--ghost" data-lafu-ln-reprice-cancel>' . esc_html__( 'Stop', 'lafu-lantern' ) . '</button></div>';
		echo '</section>';
	}

	/**
	 * Import options.
	 */
	private static function section_import() {
		$s = Lafu_Lantern_Settings::all();
		self::form_open( 'settings', 'lafu-ln-panel lafu-ln-form' );
		echo '<input type="hidden" name="section" value="import">';
		echo '<h2>' . esc_html__( 'Import', 'lafu-lantern' ) . '</h2>';
		self::segment(
			'import_status',
			(string) $s['import_status'],
			__( 'New products are', 'lafu-lantern' ),
			array(
				'draft'   => __( 'Drafts (check first)', 'lafu-lantern' ),
				'publish' => __( 'Published right away', 'lafu-lantern' ),
			)
		);
		echo '<div class="lafu-ln-row"><label class="lafu-ln-field"><span>' . esc_html__( 'Default category', 'lafu-lantern' ) . '</span>';
		wp_dropdown_categories(
			array(
				'taxonomy'          => 'product_cat',
				'name'              => 'import_category',
				'selected'          => (int) $s['import_category'],
				'show_option_none'  => __( 'None', 'lafu-lantern' ),
				'option_none_value' => 0,
				'hide_empty'        => false,
				'hierarchical'      => true,
				'orderby'           => 'name',
			)
		);
		echo '</label><label class="lafu-ln-field"><span>' . esc_html__( 'Images per product', 'lafu-lantern' ) . '</span><input type="number" min="1" max="20" name="import_images" value="' . esc_attr( (string) $s['import_images'] ) . '"></label></div>';
		self::switch_row( 'import_variants', ! empty( $s['import_variants'] ), __( 'Import every variant (colour, size…)', 'lafu-lantern' ), __( 'Off: only the cheapest variant in stock, as a simple product.', 'lafu-lantern' ) );
		self::switch_row( 'import_description', ! empty( $s['import_description'] ), __( 'Import the AliExpress description', 'lafu-lantern' ) );
		self::switch_row( 'import_specs', ! empty( $s['import_specs'] ), __( 'Put the specifications in the short description', 'lafu-lantern' ) );
		self::switch_row( 'tukes', ! empty( $s['tukes'] ), __( 'Skip unbranded mains chargers and adapters', 'lafu-lantern' ), __( 'EU product-safety authorities treat them as a fire risk. Branded devices are always fine.', 'lafu-lantern' ) );
		echo '<h3>' . esc_html__( 'Products already in your shop', 'lafu-lantern' ) . '</h3>';
		echo '<p class="lafu-ln-muted">' . esc_html__( 'Lantern never makes a second copy of an AliExpress product, also when it came from AliNext or AliDropship.', 'lafu-lantern' ) . '</p>';
		self::segment(
			'import_existing',
			(string) $s['import_existing'],
			__( 'When it is already in the shop', 'lafu-lantern' ),
			array(
				'skip'   => __( 'Skip it', 'lafu-lantern' ),
				'update' => __( 'Update its price and stock', 'lafu-lantern' ),
			)
		);
		self::segment(
			'import_trashed',
			(string) $s['import_trashed'],
			__( 'When it is in the bin', 'lafu-lantern' ),
			array(
				'skip'  => __( 'Skip it', 'lafu-lantern' ),
				'again' => __( 'Import it again', 'lafu-lantern' ),
			)
		);
		self::savebar();
		echo '</form>';
	}

	/**
	 * Attributes: AliExpress attribute names and values onto the shop's own attributes and terms.
	 */
	private static function section_attributes() {
		// The first visit only starts the scan; it runs in the background, a few products at a time.
		$scan = Lafu_Lantern_Attributes::scan_status();
		if ( '' === $scan['status'] && ! Lafu_Lantern_Attributes::seen() && ! get_option( Lafu_Lantern_Attributes::SEEN . '_scanned' ) ) {
			$scan = Lafu_Lantern_Attributes::scan_start();
		}
		$seen  = Lafu_Lantern_Attributes::seen();
		$map   = Lafu_Lantern_Attributes::map();
		$taxes = Lafu_Lantern_Attributes::taxonomies();
		uasort(
			$seen,
			static function ( $a, $b ) {
				return (int) $b['products'] - (int) $a['products'];
			}
		);
		self::form_open( 'attributes', 'lafu-ln-panel lafu-ln-form lafu-ln-attrs' );
		echo '<h2>' . esc_html__( 'Attributes', 'lafu-lantern' ) . '</h2>';
		echo '<p class="lafu-ln-hint">' . esc_html__( 'AliExpress sellers name the same thing in many ways: Color, Colour, Main Color. Map each name to one of your own attributes, so customers can filter by it and every product looks the same. New imports use the map. Products already in your shop change only when you apply it below.', 'lafu-lantern' ) . '</p>';
		if ( ! $taxes ) {
			echo '<p class="lafu-ln-reprice__held">' . esc_html__( 'Your shop has no attributes of its own yet. Add them first, for example Colour and Size.', 'lafu-lantern' ) . ' <a href="' . esc_url( admin_url( 'edit.php?post_type=product&page=product_attributes' ) ) . '">' . esc_html__( 'Add attributes', 'lafu-lantern' ) . '</a></p>';
		}
		if ( 'running' === $scan['status'] ) {
			echo '<p class="lafu-ln-muted" role="status">' . esc_html(
				sprintf(
					/* translators: 1: products read, 2: all products with variants */
					__( 'Reading the attributes of your products in the background: %1$d of %2$d. Reload this page in a moment to see them all.', 'lafu-lantern' ),
					(int) $scan['done'],
					(int) $scan['total']
				)
			) . '</p>';
		} elseif ( ! $seen ) {
			echo '<p class="lafu-ln-muted">' . esc_html__( 'No AliExpress attributes yet. They appear here when you import products with variants.', 'lafu-lantern' ) . '</p>';
		}
		echo '<p class="lafu-ln-hint" id="lafu-ln-attr-term-hint">' . esc_html__( 'Type to find a value of your attribute. Leave it empty to use a value with the same name, made for you when it is missing.', 'lafu-lantern' ) . '</p>';
		$i = 0;
		foreach ( $seen as $k => $row ) {
			$rule = isset( $map[ $k ] ) ? $map[ $k ] : array( 'do' => 'keep' );
			$tax  = isset( $rule['tax'] ) ? (string) $rule['tax'] : '';
			$pre  = 'map[' . $i . ']';
			$id   = 'lafu-ln-attr-' . $i;
			echo '<fieldset class="lafu-ln-attr" data-lafu-ln-attr><legend>' . esc_html( (string) $row['name'] ) . ' <small>' . esc_html(
				sprintf(
					/* translators: %d: number of products */
					__( 'Products: %d', 'lafu-lantern' ),
					(int) $row['products']
				)
			) . '</small></legend>';
			echo '<input type="hidden" name="' . esc_attr( $pre . '[key]' ) . '" value="' . esc_attr( (string) $k ) . '">';
			self::segment(
				$pre . '[do]',
				(string) $rule['do'],
				__( 'Attribute in your shop', 'lafu-lantern' ),
				array(
					'keep' => __( 'Keep as is', 'lafu-lantern' ),
					'map'  => __( 'Use my attribute', 'lafu-lantern' ),
					'drop' => __( 'Leave out', 'lafu-lantern' ),
				)
			);
			echo '<div class="lafu-ln-attr__map" data-lafu-ln-attr-map' . ( 'map' === $rule['do'] ? '' : ' hidden' ) . '>';
			echo '<label class="lafu-ln-field" for="' . esc_attr( $id . '-tax' ) . '"><span>' . esc_html__( 'Your attribute', 'lafu-lantern' ) . '</span><select id="' . esc_attr( $id . '-tax' ) . '" name="' . esc_attr( $pre . '[tax]' ) . '" data-lafu-ln-attr-tax><option value="">' . esc_html__( 'Choose…', 'lafu-lantern' ) . '</option>';
			foreach ( $taxes as $t => $label ) {
				echo '<option value="' . esc_attr( $t ) . '" ' . selected( $tax, $t, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select></label>';
			$picked = isset( $rule['values'] ) ? (array) $rule['values'] : array();
			$labels = array();
			if ( $picked && $tax ) {
				foreach ( Lafu_Lantern_Attributes::terms( $tax, '', array_values( $picked ) ) as $t ) {
					$labels[ $t['id'] ] = $t['label'];
				}
			}
			echo '<table class="lafu-ln-attr__values"><thead><tr><th scope="col">' . esc_html__( 'AliExpress value', 'lafu-lantern' ) . '</th><th scope="col">' . esc_html__( 'Value in your shop', 'lafu-lantern' ) . '</th></tr></thead><tbody>';
			$j = 0;
			foreach ( (array) $row['values'] as $vk => $v ) {
				$term  = isset( $picked[ $vk ] ) ? (int) $picked[ $vk ] : 0;
				$label = $term && isset( $labels[ $term ] ) ? $labels[ $term ] : '';
				$cid   = $id . '-v' . $j;
				echo '<tr><td><label for="' . esc_attr( $cid ) . '">' . esc_html( (string) $v['label'] ) . '</label></td><td>';
				echo '<input type="hidden" name="' . esc_attr( $pre . '[vk][' . $j . ']' ) . '" value="' . esc_attr( (string) $vk ) . '">';
				echo '<div class="lafu-ln-combo" data-lafu-ln-combo>';
				echo '<input type="text" id="' . esc_attr( $cid ) . '" class="lafu-ln-combo__input" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="' . esc_attr( $cid . '-list' ) . '" aria-describedby="lafu-ln-attr-term-hint" autocomplete="off" value="' . esc_attr( $label ) . '">';
				echo '<input type="hidden" name="' . esc_attr( $pre . '[term][' . $j . ']' ) . '" value="' . esc_attr( $term ? (string) $term : '' ) . '" data-lafu-ln-combo-value>';
				echo '<ul class="lafu-ln-combo__list" id="' . esc_attr( $cid . '-list' ) . '" role="listbox" aria-label="' . esc_attr( (string) $v['label'] ) . '" hidden></ul>';
				echo '</div></td></tr>';
				++$j;
			}
			echo '</tbody></table></div></fieldset>';
			++$i;
		}
		echo '<div class="lafu-ln-savebar"><button type="submit" class="lafu-ln-btn">' . esc_html__( 'Save changes', 'lafu-lantern' ) . '</button> <button type="submit" class="lafu-ln-btn lafu-ln-btn--ghost" name="rescan" value="1">' . esc_html__( 'Save and look for attributes again', 'lafu-lantern' ) . '</button></div>';
		echo '<p class="screen-reader-text" role="status" aria-live="polite" data-lafu-ln-combo-count></p>';
		echo '</form>';
		self::attributes_panel();
	}

	/**
	 * Apply the saved attribute map to products already in the shop: count first, then in the background.
	 */
	private static function attributes_panel() {
		$job = Lafu_Lantern_Attributes::status();
		echo '<section class="lafu-ln-panel lafu-ln-reprice" data-lafu-ln-attrjob data-running="' . esc_attr( 'running' === $job['status'] ? '1' : '' ) . '" aria-labelledby="lafu-ln-attrjob-title">';
		echo '<h2 id="lafu-ln-attrjob-title">' . esc_html__( 'Apply to products already in your shop', 'lafu-lantern' ) . '</h2>';
		echo '<p class="lafu-ln-hint">' . esc_html__( 'Uses the saved map. Save your changes first. Variants keep their AliExpress link, so sync and orders work as before. Running it again changes nothing more.', 'lafu-lantern' ) . '</p>';
		echo '<p><button type="button" class="lafu-ln-btn lafu-ln-btn--ghost" data-lafu-ln-attrjob-preview>' . esc_html__( 'Count products', 'lafu-lantern' ) . '</button></p>';
		echo '<div data-lafu-ln-attrjob-out aria-live="polite"></div>';
		echo '<p data-lafu-ln-attrjob-go hidden><button type="button" class="lafu-ln-btn" data-lafu-ln-attrjob-start>' . esc_html__( 'Apply to these products', 'lafu-lantern' ) . '</button></p>';
		echo '<div class="lafu-ln-reprice__job" data-lafu-ln-attrjob-job hidden><progress max="100" value="0"></progress> <span role="status"></span> <button type="button" class="lafu-ln-btn lafu-ln-btn--ghost" data-lafu-ln-attrjob-cancel>' . esc_html__( 'Stop', 'lafu-lantern' ) . '</button></div>';
		echo '</section>';
	}

	/**
	 * Sync options.
	 */
	private static function section_sync() {
		$s = Lafu_Lantern_Sync::settings();
		self::form_open( 'sync', 'lafu-ln-panel lafu-ln-form' );
		echo '<h2>' . esc_html__( 'Price and stock sync', 'lafu-lantern' ) . '</h2>';
		self::switch_row( 'sync_stock', ! empty( $s['sync_stock'] ), __( 'Sync stock', 'lafu-lantern' ), __( 'Stock follows AliExpress. A product AliExpress no longer sells goes out of stock; it is never deleted.', 'lafu-lantern' ) );
		self::switch_row( 'update_price', ! empty( $s['update_price'] ), __( 'Sync prices', 'lafu-lantern' ), __( 'Prices follow the AliExpress cost through your pricing rules. A product with a locked price never changes.', 'lafu-lantern' ) );
		echo '<div class="lafu-ln-row"><label class="lafu-ln-field"><span>' . esc_html__( 'Hold a price when the AliExpress cost jumps more than', 'lafu-lantern' ) . '</span><select name="max_jump">';
		foreach ( array( 15, 30, 50, 100, 0 ) as $pct ) {
			/* translators: %d: percent */
			$label = 0 === $pct ? __( 'Never hold', 'lafu-lantern' ) : sprintf( __( '%d%%', 'lafu-lantern' ), $pct );
			echo '<option value="' . (int) $pct . '" ' . selected( (int) $s['max_jump'], $pct, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label></div>';
		echo '<p class="lafu-ln-hint">' . esc_html__( 'A held price stays as it is and shows in the change log. Press Sync now on the product to take the new price.', 'lafu-lantern' ) . '</p>';
		echo '<div class="lafu-ln-row"><label class="lafu-ln-field"><span>' . esc_html__( 'Run every', 'lafu-lantern' ) . '</span><select name="interval">';
		foreach ( array( 1, 3, 6, 12, 24 ) as $h ) {
			/* translators: %d: hours */
			echo '<option value="' . (int) $h . '" ' . selected( (int) $s['interval'], $h, false ) . '>' . esc_html( sprintf( _n( '%d hour', '%d hours', $h, 'lafu-lantern' ), $h ) ) . '</option>';
		}
		echo '</select></label><label class="lafu-ln-field"><span>' . esc_html__( 'Products per run', 'lafu-lantern' ) . '</span><input type="number" min="1" max="200" name="batch" value="' . (int) $s['batch'] . '"></label></div>';
		echo '<p class="lafu-ln-hint">' . esc_html__( 'A run never uses more than half of the requests left today, so searching and ordering always have room.', 'lafu-lantern' ) . '</p>';
		self::savebar();
		echo '</form>';
	}

	/**
	 * Order options.
	 */
	private static function section_orders() {
		$s = Lafu_Lantern_Settings::all();
		self::form_open( 'settings', 'lafu-ln-panel lafu-ln-form' );
		echo '<input type="hidden" name="section" value="orders">';
		echo '<h2>' . esc_html__( 'Orders to AliExpress', 'lafu-lantern' ) . '</h2>';
		self::switch_row( 'auto_order', ! empty( $s['auto_order'] ), __( 'Order on AliExpress by itself when an order is paid', 'lafu-lantern' ), __( 'You still pay each AliExpress order in your AliExpress account.', 'lafu-lantern' ) );
		self::segment(
			'shipping_pick',
			(string) $s['shipping_pick'],
			__( 'Shipping method', 'lafu-lantern' ),
			array(
				'cheapest_tracked' => __( 'Cheapest with tracking', 'lafu-lantern' ),
				'cheapest'         => __( 'Cheapest', 'lafu-lantern' ),
				'fastest'          => __( 'Fastest', 'lafu-lantern' ),
				'product'          => __( 'The one saved on the product', 'lafu-lantern' ),
			)
		);
		echo '<label class="lafu-ln-field"><span>' . esc_html__( 'Note to the seller', 'lafu-lantern' ) . ' <i>' . esc_html__( 'e.g. "No invoice or price in the parcel, please."', 'lafu-lantern' ) . '</i></span><input type="text" name="order_memo" maxlength="200" value="' . esc_attr( (string) $s['order_memo'] ) . '"></label>';
		echo '<label class="lafu-ln-field"><span>' . esc_html__( 'Your phone for AliExpress orders', 'lafu-lantern' ) . ' <i>' . esc_html__( 'Used when the customer gave none. AliExpress needs a phone on every order.', 'lafu-lantern' ) . '</i></span><input type="text" name="default_phone" maxlength="20" inputmode="tel" value="' . esc_attr( (string) $s['default_phone'] ) . '"></label>';
		self::switch_row( 'phone_override', ! empty( $s['phone_override'] ), __( 'Use my phone on every AliExpress order', 'lafu-lantern' ), __( 'Carrier texts (pickup code, last pickup day, customs) then come to you, not the customer. Forward them to the customer, or they may miss their parcel.', 'lafu-lantern' ) );
		self::switch_row( 'notify_admin', ! empty( $s['notify_admin'] ), __( 'Email me when an automatic order fails', 'lafu-lantern' ) );
		self::savebar();
		echo '</form>';
	}

	/**
	 * Tracking options.
	 */
	private static function section_tracking() {
		$s = Lafu_Lantern_Settings::all();
		self::form_open( 'settings', 'lafu-ln-panel lafu-ln-form' );
		echo '<input type="hidden" name="section" value="tracking">';
		echo '<h2>' . esc_html__( 'Tracking for your customers', 'lafu-lantern' ) . '</h2>';
		echo '<p class="lafu-ln-hint">' . esc_html__( 'LAFU Lantern checks your AliExpress orders every hour. When a parcel gets its tracking number, the order gets a note and the number appears where you choose here.', 'lafu-lantern' ) . '</p>';
		self::switch_row( 'tracking_customer', ! empty( $s['tracking_customer'] ), __( 'Show tracking on the order page in My Account and in order emails', 'lafu-lantern' ) );
		self::switch_row( 'tracking_email', ! empty( $s['tracking_email'] ), __( 'Send the customer an "on its way" email', 'lafu-lantern' ) );
		self::segment(
			'tracking_link',
			(string) $s['tracking_link'],
			__( 'Tracking links open', 'lafu-lantern' ),
			array(
				'17track'    => '17TRACK',
				'parcelsapp' => 'Parcels',
				'aliexpress' => __( 'Cainiao (AliExpress)', 'lafu-lantern' ),
			)
		);
		self::switch_row( 'tracking_carrier', ! empty( $s['tracking_carrier'] ), __( 'Open the local carrier\'s page when Lantern knows the carrier', 'lafu-lantern' ), __( 'Posti, Matkahuolto, PostNord, Bring, DHL, UPS, GLS, DPD. Other numbers open the site above.', 'lafu-lantern' ) );
		self::switch_row( 'tracking_neutral', ! empty( $s['tracking_neutral'] ), __( 'Hide AliExpress and China in what customers see', 'lafu-lantern' ), __( 'Carrier names and tracking events without AliExpress, Cainiao, China or Chinese cities.', 'lafu-lantern' ) );
		$st = Lafu_Lantern_Shipment_Tracking::plugin_name();
		if ( '' !== $st ) {
			/* translators: %s: plugin name, e.g. WooCommerce Shipment Tracking */
			self::switch_row( 'st_sync', ! empty( $s['st_sync'] ), sprintf( __( 'Add tracking numbers to %s', 'lafu-lantern' ), $st ), __( 'Every AliExpress parcel is added to the order\'s list there, a second parcel after the first. Customers still see each number once.', 'lafu-lantern' ) );
		}
		self::segment(
			'complete_on',
			(string) $s['complete_on'],
			__( 'Mark the order Completed', 'lafu-lantern' ),
			array(
				'never'     => __( 'Myself', 'lafu-lantern' ),
				'shipped'   => __( 'When every parcel is sent', 'lafu-lantern' ),
				'delivered' => __( 'When every parcel is delivered', 'lafu-lantern' ),
			)
		);
		/* translators: %s: shortcode */
		echo '<p class="lafu-ln-hint">' . esc_html( sprintf( __( 'A tracking page for guests: put %s on any page. Customers enter their order number and email.', 'lafu-lantern' ), '[' . Lafu_Lantern_Tracking::SHORTCODE . ']' ) ) . '</p>';
		echo '<p><a class="lafu-ln-link" href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=email&section=lafu_lantern_email_shipped' ) ) . '">' . esc_html__( 'Edit the "on its way" email', 'lafu-lantern' ) . '</a></p>';
		self::savebar();
		echo '</form>';
	}

	/**
	 * Storefront options.
	 */
	private static function section_storefront() {
		$s = Lafu_Lantern_Settings::all();
		self::form_open( 'settings', 'lafu-ln-panel lafu-ln-form' );
		echo '<input type="hidden" name="section" value="storefront">';
		echo '<h2>' . esc_html__( 'Storefront', 'lafu-lantern' ) . '</h2>';
		self::switch_row( 'delivery_estimate', ! empty( $s['delivery_estimate'] ), __( 'Show the delivery time on product pages', 'lafu-lantern' ), __( 'From the AliExpress shipping method, e.g. "Delivery in 7–12 days".', 'lafu-lantern' ) );
		self::savebar();
		echo '</form>';
	}

	/**
	 * Move from another plugin.
	 */
	private static function section_move() {
		$found = Lafu_Lantern_Migration::detected();
		echo '<section class="lafu-ln-panel">';
		echo '<h2>' . esc_html__( 'Move your products to LAFU Lantern', 'lafu-lantern' ) . '</h2>';
		echo '<p>' . esc_html__( 'LAFU Lantern reads the other plugin\'s saved data and adds its own next to it. Nothing of the other plugin is changed or deleted, so you can go back. Start with a dry run.', 'lafu-lantern' ) . '</p>';
		if ( ! $found ) {
			echo '<p class="lafu-ln-muted">' . esc_html__( 'No products from AliNext (Ali2Woo) or AliDropship were found in this shop.', 'lafu-lantern' ) . '</p></section>';
			return;
		}
		foreach ( $found as $m ) {
			echo '<div class="lafu-ln-migrate" data-from="' . esc_attr( $m->id() ) . '">';
			echo '<h3>' . esc_html( $m->label() ) . '</h3>';
			echo '<div class="lafu-ln-actions">';
			echo '<button type="button" class="lafu-ln-btn lafu-ln-btn--ghost lafu-ln-dry">' . esc_html__( 'Dry run', 'lafu-lantern' ) . '</button>';
			echo '<button type="button" class="lafu-ln-btn lafu-ln-apply" disabled>' . esc_html__( 'Move products', 'lafu-lantern' ) . '</button>';
			echo '</div>';
			echo '<div class="lafu-ln-migrate__out" role="status" aria-live="polite"></div>';
			echo '</div>';
		}
		echo '</section>';
	}

	/* ---------------------------------------------------------------- Dialogs */

	/**
	 * Dialogs: licence key, AliExpress token, change log, import preview.
	 */
	private static function dialogs() {
		?>
		<dialog class="lafu-ln-modal lafu-ln-modal--small" data-lafu-ln-dialog="key" aria-labelledby="lafu-ln-key-title">
			<div class="lafu-ln-modal__head"><h2 id="lafu-ln-key-title"><?php esc_html_e( 'Licence key', 'lafu-lantern' ); ?></h2><button type="button" class="lafu-ln-modal__close" data-lafu-ln-close aria-label="<?php esc_attr_e( 'Close', 'lafu-lantern' ); ?>">&times;</button></div>
			<?php self::form_open( 'license', 'lafu-ln-form lafu-ln-modal__body' ); ?>
				<label class="lafu-ln-field"><span><?php esc_html_e( 'Key', 'lafu-lantern' ); ?></span><input type="password" name="license_key" autocomplete="off" required placeholder="oma_lic_…"></label>
				<p class="lafu-ln-muted"><?php esc_html_e( 'You find it in your LAFU account under Licences.', 'lafu-lantern' ); ?> <a href="<?php echo esc_url( self::ACCOUNT_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open my account', 'lafu-lantern' ); ?></a></p>
				<div class="lafu-ln-actions"><button type="submit" class="lafu-ln-btn"><?php esc_html_e( 'Save key', 'lafu-lantern' ); ?></button><button type="button" class="lafu-ln-btn lafu-ln-btn--ghost" data-lafu-ln-close><?php esc_html_e( 'Cancel', 'lafu-lantern' ); ?></button></div>
			</form>
		</dialog>
		<dialog class="lafu-ln-modal lafu-ln-modal--small" data-lafu-ln-dialog="token" aria-labelledby="lafu-ln-token-title">
			<div class="lafu-ln-modal__head"><h2 id="lafu-ln-token-title"><?php esc_html_e( 'Paste an AliExpress token', 'lafu-lantern' ); ?></h2><button type="button" class="lafu-ln-modal__close" data-lafu-ln-close aria-label="<?php esc_attr_e( 'Close', 'lafu-lantern' ); ?>">&times;</button></div>
			<?php self::form_open( 'ae_paste', 'lafu-ln-form lafu-ln-modal__body' ); ?>
				<p class="lafu-ln-muted"><?php esc_html_e( 'Only when one-click sign-in is not possible, e.g. a token from your own AliExpress app.', 'lafu-lantern' ); ?></p>
				<label class="lafu-ln-field"><span><?php esc_html_e( 'Access token', 'lafu-lantern' ); ?></span><input type="password" name="access_token" autocomplete="off" required></label>
				<label class="lafu-ln-field"><span><?php esc_html_e( 'Refresh token', 'lafu-lantern' ); ?> <i><?php esc_html_e( 'optional', 'lafu-lantern' ); ?></i></span><input type="password" name="refresh_token" autocomplete="off"></label>
				<label class="lafu-ln-field"><span><?php esc_html_e( 'Valid until', 'lafu-lantern' ); ?></span><input type="date" name="expires"></label>
				<div class="lafu-ln-actions"><button type="submit" class="lafu-ln-btn"><?php esc_html_e( 'Save token', 'lafu-lantern' ); ?></button><button type="button" class="lafu-ln-btn lafu-ln-btn--ghost" data-lafu-ln-close><?php esc_html_e( 'Cancel', 'lafu-lantern' ); ?></button></div>
			</form>
		</dialog>
		<dialog class="lafu-ln-modal" data-lafu-ln-dialog="log" aria-labelledby="lafu-ln-log-title">
			<div class="lafu-ln-modal__head"><h2 id="lafu-ln-log-title"><?php esc_html_e( 'Change log', 'lafu-lantern' ); ?></h2><button type="button" class="lafu-ln-modal__close" data-lafu-ln-close aria-label="<?php esc_attr_e( 'Close', 'lafu-lantern' ); ?>">&times;</button></div>
			<div class="lafu-ln-modal__body"><?php self::log_table( 300 ); ?></div>
		</dialog>
		<dialog class="lafu-ln-modal lafu-ln-modal--order" data-lafu-ln-dialog="order" aria-labelledby="lafu-ln-order-title">
			<div class="lafu-ln-modal__head"><h2 id="lafu-ln-order-title"><?php esc_html_e( 'Order on AliExpress', 'lafu-lantern' ); ?></h2><button type="button" class="lafu-ln-modal__close" data-lafu-ln-close aria-label="<?php esc_attr_e( 'Close', 'lafu-lantern' ); ?>">&times;</button></div>
			<div class="lafu-ln-modal__body" data-lafu-ln-order></div>
		</dialog>
		<dialog class="lafu-ln-modal" data-lafu-ln-dialog="preview" aria-labelledby="lafu-ln-preview-title">
			<div class="lafu-ln-modal__head"><h2 id="lafu-ln-preview-title"><?php esc_html_e( 'Import preview', 'lafu-lantern' ); ?></h2><button type="button" class="lafu-ln-modal__close" data-lafu-ln-close aria-label="<?php esc_attr_e( 'Close', 'lafu-lantern' ); ?>">&times;</button></div>
			<div class="lafu-ln-modal__body" data-lafu-ln-preview><p class="lafu-ln-muted" role="status"><?php esc_html_e( 'Loading…', 'lafu-lantern' ); ?></p></div>
			<template data-lafu-ln-catoptions>
				<?php
				wp_dropdown_categories(
					array(
						'taxonomy'          => 'product_cat',
						'name'              => 'categories',
						'id'                => 'lafu-ln-pv-cat',
						'show_option_none'  => __( 'No category', 'lafu-lantern' ),
						'option_none_value' => 0,
						'hide_empty'        => false,
						'hierarchical'      => true,
						'orderby'           => 'name',
					)
				);
				?>
			</template>
		</dialog>
		<?php
	}

	/* ---------------------------------------------------------------- Saving */

	/**
	 * Every form post needs the shop manager capability (the nonce is checked in each handler).
	 */
	private static function cap() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'lafu-lantern' ) );
		}
	}

	/**
	 * Save licence.
	 */
	public static function save_license() {
		self::cap();
		check_admin_referer( 'lafu_lantern_license' );
		$key    = isset( $_POST['license_key'] ) ? sanitize_text_field( wp_unslash( $_POST['license_key'] ) ) : '';
		$result = Lafu_Lantern_License::save( $key );
		self::back( 'connection', $result['ok'], $result['message'] );
	}

	/**
	 * Remove licence.
	 */
	public static function save_license_remove() {
		self::cap();
		check_admin_referer( 'lafu_lantern_license_remove' );
		Lafu_Lantern_License::remove();
		self::back( 'connection', true, __( 'Licence removed from this shop.', 'lafu-lantern' ) );
	}

	/**
	 * Start AliExpress sign-in.
	 */
	public static function save_ae_connect() {
		self::cap();
		check_admin_referer( 'lafu_lantern_ae_connect' );
		$result = Lafu_Lantern_Account::start_oauth();
		if ( empty( $result['ok'] ) ) {
			self::back( 'connection', false, $result['message'] );
		}
		// The service answers with the AliExpress sign-in page; only an AliExpress host is followed.
		$host = strtolower( (string) wp_parse_url( $result['url'], PHP_URL_HOST ) );
		if ( 'https' !== wp_parse_url( $result['url'], PHP_URL_SCHEME ) || ! preg_match( '/(^|\.)aliexpress\.com$/', $host ) ) {
			self::back( 'connection', false, __( 'LAFU Lantern answered with an unexpected sign-in address. Try again in a moment.', 'lafu-lantern' ) );
		}
		add_filter(
			'allowed_redirect_hosts',
			static function ( $hosts ) use ( $host ) {
				$hosts[] = $host;
				return $hosts;
			}
		);
		wp_safe_redirect( $result['url'] );
		exit;
	}

	/**
	 * Save a pasted token.
	 */
	public static function save_ae_paste() {
		self::cap();
		check_admin_referer( 'lafu_lantern_ae_paste' );
		$token   = isset( $_POST['access_token'] ) ? sanitize_text_field( wp_unslash( $_POST['access_token'] ) ) : '';
		$refresh = isset( $_POST['refresh_token'] ) ? sanitize_text_field( wp_unslash( $_POST['refresh_token'] ) ) : '';
		$expires = isset( $_POST['expires'] ) && '' !== $_POST['expires'] ? strtotime( sanitize_text_field( wp_unslash( $_POST['expires'] ) ) . ' 23:59:59' ) : false;
		if ( '' === $token ) {
			self::back( 'connection', false, __( 'Paste the access token.', 'lafu-lantern' ) );
		}
		Lafu_Lantern_Account::save(
			array(
				'accessToken'  => $token,
				'refreshToken' => $refresh,
				'expiresAt'    => $expires ? $expires * 1000 : ( time() + 30 * DAY_IN_SECONDS ) * 1000,
			)
		);
		self::back( 'connection', true, __( 'Token saved.', 'lafu-lantern' ) );
	}

	/**
	 * Disconnect AliExpress.
	 */
	public static function save_ae_disconnect() {
		self::cap();
		check_admin_referer( 'lafu_lantern_ae_disconnect' );
		Lafu_Lantern_Account::disconnect();
		self::back( 'connection', true, __( 'AliExpress disconnected.', 'lafu-lantern' ) );
	}

	/**
	 * Create a Chrome extension connection code.
	 */
	public static function save_ext_code() {
		self::cap();
		check_admin_referer( 'lafu_lantern_ext_code' );
		Lafu_Lantern_Extension::create_code();
		wp_safe_redirect( self::url( 'settings', array( 'section' => 'connection' ) ) );
		exit;
	}

	/**
	 * Disconnect the Chrome extension.
	 */
	public static function save_ext_off() {
		self::cap();
		check_admin_referer( 'lafu_lantern_ext_off' );
		Lafu_Lantern_Extension::disable();
		self::back( 'connection', true, __( 'The extension is disconnected.', 'lafu-lantern' ) );
	}

	/**
	 * The named fields of the form that was just posted, sanitized. Callers check the nonce first.
	 *
	 * @param string[] $keys   Fields to read.
	 * @param string[] $arrays Fields that are lists (one value per row).
	 * @return array
	 */
	private static function posted( array $keys, array $arrays = array() ) {
		$out = array();
		foreach ( $keys as $key ) {
			if ( ! isset( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller checked the nonce.
				continue;
			}
			if ( in_array( $key, $arrays, true ) ) {
				$list        = is_array( $_POST[ $key ] ) ? map_deep( wp_unslash( $_POST[ $key ] ), 'sanitize_text_field' ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller checked the nonce.
				$out[ $key ] = array_map( array( __CLASS__, 'clean_value' ), $list ); // Keeps the row numbers.
			} else {
				$out[ $key ] = is_array( $_POST[ $key ] ) ? '' : sanitize_text_field( wp_unslash( $_POST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller checked the nonce.
			}
		}
		return $out;
	}

	/**
	 * One posted value as plain text; anything that is not a single value becomes empty.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function clean_value( $value ) {
		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
	}

	/**
	 * Save pricing.
	 */
	public static function save_pricing() {
		self::cap();
		check_admin_referer( 'lafu_lantern_pricing' );
		Lafu_Lantern_Pricing::save(
			self::posted(
				array( 'rule_from', 'rule_to', 'rule_type', 'rule_value', 'default_type', 'default_value', 'rounding', 'ship_to', 'include_shipping', 'default_shipping', 'vat', 'duty', 'compare_factor' ),
				array( 'rule_from', 'rule_to', 'rule_type', 'rule_value' )
			)
		);
		self::back( 'pricing', true, __( 'Pricing saved. New imports use it now; your products follow on the hourly sync. Use Apply to all products below to see the changes and apply them at once.', 'lafu-lantern' ) );
	}

	/**
	 * Save sync settings.
	 */
	public static function save_sync() {
		self::cap();
		check_admin_referer( 'lafu_lantern_sync' );
		Lafu_Lantern_Sync::save( self::posted( array( 'sync_stock', 'interval', 'batch', 'update_price', 'max_jump' ) ) );
		self::back( 'sync', true, __( 'Sync settings saved.', 'lafu-lantern' ) );
	}

	/**
	 * Save the attribute map.
	 */
	public static function save_attributes() {
		self::cap();
		check_admin_referer( 'lafu_lantern_attributes' );
		$rows = isset( $_POST['map'] ) && is_array( $_POST['map'] ) ? map_deep( wp_unslash( $_POST['map'] ), 'sanitize_text_field' ) : array();
		Lafu_Lantern_Attributes::save( $rows );
		if ( ! empty( $_POST['rescan'] ) ) {
			Lafu_Lantern_Attributes::scan_start();
			self::back( 'attributes', true, __( 'Map saved. Lantern is looking for attributes again in the background.', 'lafu-lantern' ) );
		}
		self::back( 'attributes', true, __( 'Map saved.', 'lafu-lantern' ) );
	}

	/**
	 * Save one section of the import, order, tracking or storefront settings.
	 */
	public static function save_settings() {
		self::cap();
		check_admin_referer( 'lafu_lantern_settings' );
		$section = isset( $_POST['section'] ) ? sanitize_key( wp_unslash( $_POST['section'] ) ) : '';
		$keys    = array(
			'import'     => array( 'import_status', 'import_category', 'import_images', 'import_description', 'import_specs', 'import_variants', 'tukes', 'import_existing', 'import_trashed' ),
			'orders'     => array( 'auto_order', 'shipping_pick', 'order_memo', 'default_phone', 'phone_override', 'notify_admin' ),
			'tracking'   => array( 'tracking_customer', 'tracking_email', 'tracking_link', 'tracking_carrier', 'tracking_neutral', 'st_sync', 'complete_on' ),
			'storefront' => array( 'delivery_estimate' ),
		);
		if ( ! isset( $keys[ $section ] ) ) {
			self::back( 'connection', false, __( 'Unknown settings section.', 'lafu-lantern' ) );
		}
		Lafu_Lantern_Settings::save( self::posted( $keys[ $section ] ), $keys[ $section ] );
		if ( 'tracking' === $section ) {
			$email            = get_option( 'woocommerce_lafu_lantern_shipped_settings', array() );
			$email            = is_array( $email ) ? $email : array();
			$email['enabled'] = Lafu_Lantern_Settings::get( 'tracking_email' ) ? 'yes' : 'no';
			update_option( 'woocommerce_lafu_lantern_shipped_settings', $email );
		}
		self::back( $section, true, __( 'Settings saved.', 'lafu-lantern' ) );
	}
}
