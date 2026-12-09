<?php

namespace App\Http\Controllers;

use App\Models\ActionApproval;
use App\Models\Card;
use App\Models\FoodItem;
use App\Models\FoodItemCurrentStock;
use App\Models\FoodItemPrice;
use App\Models\Locker;
use App\Models\LockerAllocation;
use App\Models\LockerPrice;
use App\Models\Location;
use App\Models\LiquorServing;
use App\Models\Member;
use App\Models\MiscItem;
use App\Models\MiscItemPrice;
use App\Models\MemberAddOn;
use App\Models\MemberCardMapping;
use App\Models\MembershipFormDetail;
use App\Models\MembershipPurchaseHistory;
use App\Models\MembershipType;
use App\Models\PaymentHistory;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\Offer;
use App\Models\OfferItem;
use App\Models\StockLedger;
use App\Models\StockWarehouse;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\BarStockController;

class ActionApprovalController extends Controller
{
    public function index()
    {
        try {

            $title = 'Action Approval list';
            $page_title = 'Action Approval Member';

            $clubId = club_id();

            $swimmingMembershipId = MembershipType::where('name', 'Swimming Membership')->value('id');

            $clubMembershipId = MembershipType::where('name', 'Club Membership')->value('id');

            $swimmingMembershipData = ActionApproval::with(['operatorDetails','entity'])
                ->where('maker_user_id', '!=', Auth::id())
                ->where('membership_type_id', $swimmingMembershipId)
                ->where('status', 'pending')
                ->latest()
                ->get();

            // $swimmingMembershipData = ActionApproval::with('operatorDetails')
            //     ->where('maker_user_id', '!=', Auth::id())
            //     ->where(function ($q) use ($swimmingMembershipId) {

            //         $q->where('membership_type_id', $swimmingMembershipId)
            //         ->orWhere('module', 'member_delete');

            //     })
            //     ->where('status', 'pending')
            //     ->latest()
            //     ->get();

            // $swimmingMembershipData = ActionApproval::with('operatorDetails')
            //     ->where('maker_user_id', '!=', Auth::id())
            //     ->where('status', 'pending')
            //     ->where(function ($q) use ($swimmingMembershipId) {

            //         $q->where('membership_type_id', $swimmingMembershipId)

            //         ->orWhere(function ($sub) use ($swimmingMembershipId) {

            //             $sub->where('module', 'member_delete')
            //                 ->whereHas('entity.memberDetail', function ($m) use ($swimmingMembershipId) {
            //                     $m->where('membership_type_id', $swimmingMembershipId);
            //                 });

            //         });

            //     })
            //     ->latest()
            //     ->get();

            $clubMembershipData = ActionApproval::with(['operatorDetails','entity'])
                ->where('maker_user_id', '!=', Auth::id())
                ->where('membership_type_id', $clubMembershipId)
                ->where('status', 'pending')
                ->latest()
                ->get();

            $clubMembershipData->each(function ($row) {
                if ($row->module === 'plan_renewal' && $row->entity) {
                    $row->entity->load('member:id,name', 'membershipPlanType:id,name');
                }
            });

            // $clubMembershipData = ActionApproval::with('operatorDetails')
            //     ->where('maker_user_id', '!=', Auth::id())
            //     ->where(function ($q) use ($clubMembershipId) {

            //         $q->where('membership_type_id', $clubMembershipId)
            //         ->orWhere('module', 'member_delete');

            //     })
            //     ->where('status', 'pending')
            //     ->latest()
            //     ->get();

            // $clubMembershipData = ActionApproval::with('operatorDetails')
            //     ->where('maker_user_id', '!=', Auth::id())
            //     ->where('status', 'pending')
            //     ->where(function ($q) use ($clubMembershipId) {

            //         $q->where('membership_type_id', $clubMembershipId)

            //         ->orWhere(function ($sub) use ($clubMembershipId) {

            //             $sub->where('module', 'member_delete')
            //                 ->whereHas('entity.memberDetail', function ($m) use ($clubMembershipId) {
            //                     $m->where('membership_type_id', $clubMembershipId);
            //                 });

            //         });

            //     })
            //     ->latest()
            //     ->get();
            // dd($data);

            $cards = Card::where('club_id', $clubId)
                ->where('status', 'active')
                ->get();

            return view('action_approval.list', compact(
                'title',
                'page_title',
                'swimmingMembershipData',
                'clubMembershipData',
                'cards'
            ));
        } catch (\Throwable $th) {
            return $th->getMessage();
        }
    }

    public function offerApprovalList()
    {
        try {
            $title      = 'Offer Approval List';
            $page_title = 'Offer Approval';

            $clubId = club_id();

            $offerApprovalData = ActionApproval::with(['operatorDetails', 'entity.offerType', 'entity.offerItems.foodItem'])
                ->where('club_id', $clubId)
                ->where('module', 'offer')
                ->where('maker_user_id', '!=', Auth::id())
                ->where('status', 'pending')
                ->latest()
                ->get();

            return view('action_approval.offer.list', compact('title', 'page_title', 'offerApprovalData'));
        } catch (\Throwable $th) {
            return $th->getMessage();
        }
    }

    public function foodItemPriceList()
    {
        try {
                $title = 'Food Item Price Approval List';
                $page_title = 'Food Item Price Approval';

                $clubId = club_id();
                // return 68736;

                $foodPriceData = ActionApproval::with('operatorDetails','entity')
                                            ->where('club_id', $clubId)
                                            ->whereIn('module', ['food_price_update', 'food_item_create', 'food_item_update', 'food_item_delete'])
                                            ->where('status', 'pending')
                                            ->where('maker_user_id', '!=', Auth::id())
                                            ->latest()
                                            ->get();

                return view('action_approval.food_item_price.list',compact('title','page_title','foodPriceData'));
        }

        catch (\Throwable $th) {
            return $th->getMessage();
        }

    }

    public function approve($id)
    {
        try {

            $data = ActionApproval::findOrFail($id);

            if ($data->status != "pending") {
                return response()->json([
                    'statusCode' => 403,
                    'message' => 'Approval Cannot Be Possible'
                ]);
            }

            if ($data->maker_user_id === Auth::id()) {
                return response()->json([
                    'statusCode' => 403,
                    'message' => 'You cannot approve your own request.'
                ]);
            }

            if ($data->module == 'member_edit') {
                $payloadJson = $data->request_payload;
                $payload = json_decode($payloadJson);
                // return $payload;
                $clubId = club_id();
                $memberId = $payload->member_id;

                // $exists = Member::where('email', $payload->swim_email)
                //     ->where('club_id', $clubId)
                //     ->exists();

                // if ($exists) {
                //     return response()->json([
                //         'statusCode' => 409,
                //         'message' => 'Email already exists'
                //     ]);
                // }

                // Club member email (optional): re-check duplicate at approval time
                $payloadEmail = trim((string) ($payload->email ?? ''));
                if ($payloadEmail !== '') {
                    $memberForCheck = Member::find($memberId);

                    $emailExists = $memberForCheck && Member::where('email', $payloadEmail)
                        ->where('membership_type_id', $memberForCheck->membership_type_id)
                        ->where('club_id', $memberForCheck->club_id)
                        ->where('id', '!=', $memberForCheck->id)
                        ->exists();

                    if ($emailExists) {
                        return response()->json([
                            'statusCode' => 409,
                            'message' => 'Member already registered with this membership type'
                        ]);
                    }
                }

                DB::beginTransaction();

                $member = Member::find($memberId);

                // if ($member->image && $payload->image != $member->image && file_exists(public_path($member->image))) {
                //     unlink(public_path($member->image));
                // }



                $memberDetail = MembershipFormDetail::where('member_id', $memberId)->first();

                $membershipType = MembershipType::find($memberDetail->membership_type_id);

                $membershipTypeName = $membershipType->name;


                if ($membershipTypeName == 'Club Membership') {

                    if ($member->image && $payload->image != $member->image && file_exists(public_path($member->image))) {
                        unlink(public_path($member->image));
                    }

                    if ($member->spouse_image && isset($memberDetail->details['spouse_image']) && $payload->spouse_image != $memberDetail->details['spouse_image'] && file_exists(public_path($memberDetail->details['spouse_image']))) {
                        unlink(public_path($memberDetail->details['spouse_image']));
                    }

                    $member->update([
                        'name'        => ucwords($payload->name),
                        'email'       => $payload->email,
                        'phone'       => $payload->phone,
                        'address'     => $payload->address,
                        'image'       => $payload->image,
                        'status'      => $payload->club_status
                    ]);


                    // Old: replaced the whole details array (lost spouse_member_code / dob / doa / exempted)
                    // $memberDetail->update([
                    //     'details' => [
                    //
                    //         'blood_grp' => $payload->blood_grp,
                    //         'spouse_name' => ucwords($payload->spouse_name),
                    //         'spouse_email' => $payload->spouse_email,
                    //         'spouse_phone' => $payload->spouse_phone,
                    //         'spouse_blood_grp' => $payload->spouse_blood_grp,
                    //         'spouse_address' => $payload->spouse_address,
                    //         'spouse_image' => $payload->spouse_image,
                    //
                    //     ]
                    // ]);

                    // Keep existing keys (spouse_member_code, dob, doa, exempted...) and overwrite only the form fields
                    $memberDetail->update([
                        'details' => array_merge($memberDetail->details ?? [], [
                            'blood_grp' => $payload->blood_grp,
                            'spouse_name' => ucwords($payload->spouse_name),
                            'spouse_email' => $payload->spouse_email,
                            'spouse_phone' => $payload->spouse_phone,
                            'spouse_blood_grp' => $payload->spouse_blood_grp,
                            'spouse_address' => $payload->spouse_address,
                            'spouse_image' => $payload->spouse_image,
                        ])
                    ]);
                }

                if ($membershipTypeName == 'Swimming Membership') {

                    if ($member->image && ($payload->swim_image ?? null) != $member->image && file_exists(public_path($member->image))) {
                        unlink(public_path($member->image));
                    }

                    if ($member->swim_guardian_image && ($payload->swim_guardian_image ?? null) != $memberDetail->details['guardian_image'] && file_exists(public_path($memberDetail->details['guardian_image']))) {
                        unlink(public_path($memberDetail->details['guardian_image']));
                    }

                    $member->update([
                        'name'        => ucwords($payload->swim_name ?? ''),
                        'email'       => $payload->swim_email ?? null,
                        'phone'       => $payload->swim_phone ?? null,
                        'address'     => $payload->swim_address ?? null,
                        'image'       => $payload->swim_image ?? null,
                        'status'      => $payload->swim_status ?? $member->status
                    ]);

                    $details = [
                        'police_station' => $payload->swim_member_police_station ?? null,
                        'age' => $payload->swim_age ?? null,
                        'sex' => $payload->swim_sex ?? null,
                        'height' => $payload->swim_height ?? null,
                        'weight' => $payload->swim_weight ?? null,
                        'pulse_rate' => $payload->swim_pulse_rate ?? null,
                        'batch' => $payload->swim_batch ?? null,
                        'vaccination' => $payload->swim_vaccination ?? null,
                        'i_agree' => !empty($payload->swim_i_agree) ? 1 : 0,
                        'guardian_name' => ucwords($payload->swim_guardian_name ?? ''),
                        'guardian_occupation' => $payload->swim_guardian_occupation ?? null,
                        'guardian_image' => $payload->swim_guardian_image ?? null,
                    ];

                    if (isset($payload->swim_disease)) {
                        $details['disease'] = $payload->swim_disease;
                    }


                    $memberDetail->update([
                        'details' => $details
                    ]);

                    // if (isset($payload->swim_disease)) {
                    //     $memberDetail->update([
                    //         'details' => [
                    //             'disease' => $payload->swim_disease,
                    //         ]
                    //     ]);
                    // }
                }






                if (isset($payload->swim_card_id) && $payload->swim_card_id) {
                    $this->assignCardToMember($member->id, (int) $payload->swim_card_id, 'member', $clubId);
                } elseif (isset($payload->card_id) && $payload->card_id) {
                    $this->assignCardToMember($member->id, (int) $payload->card_id, 'member', $clubId);
                }

                if (isset($payload->spouse_card_id) && $payload->spouse_card_id) {
                    $this->assignCardToMember($member->id, (int) $payload->spouse_card_id, 'spouse', $clubId);
                }


                DB::commit();
            }

            if ($data->module == 'member_create') {

                $clubId = club_id();
                $memberId = $data->entity_id;

                // DB::beginTransaction();

                $member = Member::find($memberId);

                $membershipPlanPurchase = MembershipPurchaseHistory::where('club_id', $clubId)
                    ->where('member_id', $memberId)
                    ->where('status', 'pending')
                    ->first();

                if ($membershipPlanPurchase) {
                    $membershipPlanPurchase->update([
                        'status' => 'active'
                    ]);
                }

                $member->update([
                    'status'      => 'active'
                ]);
            }

            if ($data->module == 'plan_renewal') {
                $purchase = MembershipPurchaseHistory::find($data->entity_id);
                if ($purchase) {
                    $purchase->update(['status' => 'active']);
                }
            }

            if ($data->module == 'member_delete') {

                DB::beginTransaction();

                $member = Member::find($data->entity_id);

                if ($member) {

                    $cardMappings = MemberCardMapping::where('member_id', $member->id)->get();

                    foreach ($cardMappings as $cardMapping) {
                        $card = Card::find($cardMapping->card_id);
                        $cardMapping->delete();

                        if ($card) {
                            $card->update(['is_assigned' => 0]);
                        }
                    }

                    $lockerAllocation = LockerAllocation::where('member_id', $member->id)->first();

                    $locker = null;

                    if($lockerAllocation){
                        $locker = Locker::find($lockerAllocation->locker_id);
                    }

                    if($lockerAllocation){
                        $lockerAllocation->delete();
                    }

                    if($locker){
                        $locker->update([
                            'status' => 'available',
                        ]);
                    }

                    $member->delete();

                    // $approvalRequests = ActionApproval::where('club_id', $clubId)
                    //                                   ->where('entity_id', $id)
                    //                                   ->where('status', 'pending')
                    //                                   ->delete();
                }

                DB::commit();
            }

            if ($data->module == 'offer') {
                $offer = Offer::find($data->entity_id);
                if ($offer) {
                    if ($data->action_type === 'create') {
                        $offer->update(['status' => 'active']);

                    } elseif ($data->action_type === 'update') {
                        $payload = is_array($data->request_payload)
                            ? $data->request_payload
                            : json_decode($data->request_payload, true);
                        $new = $payload['new'];

                        $offer->update([
                            'name'           => $new['name'],
                            'offer_type_id'  => $new['offer_type_id'],
                            'applies_to'     => $new['applies_to'],
                            'discount_value' => $new['discount_value'] ?? 0,
                            'buy_qty'        => $new['buy_qty'] ?? null,
                            'get_qty'        => $new['get_qty'] ?? null,
                            'start_at'       => $new['start_at'],
                            'end_at'         => $new['end_at'],
                            'status'         => 'active',
                        ]);

                        // items_detail carries each item's resolved menu_label/
                        // picker_key from the moment the edit was submitted (see
                        // OfferManageController::update()) — replay it verbatim so
                        // the item picker still highlights the exact menu entry
                        // that was actually chosen, not every entry on that item.
                        $volumeRule = !empty($new['volume_ml']) ? (int) $new['volume_ml'] : null;
                        OfferItem::where('offer_id', $offer->id)->delete();
                        foreach (($new['items_detail'] ?? []) as $detail) {
                            OfferItem::create([
                                'offer_id'      => $offer->id,
                                'food_items_id' => $detail['food_items_id'],
                                'rules'         => array_filter([
                                    'volume_ml'  => $volumeRule,
                                    'menu_label' => $detail['menu_label'] ?? null,
                                    'picker_key' => $detail['picker_key'] ?? null,
                                ], fn($v) => $v !== null),
                            ]);
                        }

                    } elseif ($data->action_type === 'delete') {
                        OfferItem::where('offer_id', $offer->id)->delete();
                        $offer->delete();
                    }
                }
            }

            if($data->module == 'food_price_update' || $data->module == 'liquor_price_update' || $data->module == 'beverage_price_update'){

                $payload  = is_array($data->request_payload) ? (object) $data->request_payload : json_decode($data->request_payload);
                $itemId   = $data->entity_id;
                $newPrice = $payload->new_price;

                DB::beginTransaction();

                $currentPrice = FoodItemPrice::where('item_id', $itemId)
                                             ->where('is_active', 1)
                                             ->first();

                if ($currentPrice) {
                    $currentPrice->update([
                        'is_active'    => 0,
                        'effective_to' => now()
                    ]);
                }

                FoodItemPrice::create([
                    'item_id'        => $itemId,
                    'price'          => $newPrice,
                    'effective_from' => now(),
                    'is_active'      => 1
                ]);

                DB::commit();
            }

            if ($data->module == 'food_item_create') {
                $payload = is_array($data->request_payload) ? (object) $data->request_payload : json_decode($data->request_payload);
                $item    = FoodItem::find($data->entity_id);
                if ($item) {
                    $item->update(['is_active' => $payload->status ?? 1]);
                }
            }

            if ($data->module == 'food_item_update') {
                $payload = is_array($data->request_payload) ? (object) $data->request_payload : json_decode($data->request_payload);
                $item    = FoodItem::find($data->entity_id);
                if ($item) {
                    $item->update([
                        'name'        => $payload->item_name,
                        'category_id' => $payload->category_id,
                        'image'       => $payload->image,
                        'code'        => $payload->code,
                        'is_active'   => $payload->is_active,
                    ]);
                }
            }

            if ($data->module == 'food_item_delete') {
                $item = FoodItem::find($data->entity_id);
                if ($item) {
                    $item->delete();
                }
            }

            if ($data->module == 'locker_purchase') {
                $payload = is_array($data->request_payload)
                    ? $data->request_payload
                    : json_decode($data->request_payload, true);

                // $lockerId = $payload['locker_id'] ?? null;
                $lockerAllocationId = $payload['locker_allocation_id'] ?? null;
                $memberId = $data->entity_id;
                $lockerPrice = $payload['locker_price'] ?? 0;

                DB::beginTransaction();

                $allocation = null;
                if ($lockerAllocationId) {
                    $allocation = LockerAllocation::where('id', $lockerAllocationId)
                        ->where('member_id', $memberId)
                        ->first();
                }

                if ($allocation) {
                    $allocation->update([
                        'status' => 'active',
                    ]);
                }

                DB::commit();
            }

            if ($data->module == 'liquor_item_create') {
                $payload = is_array($data->request_payload) ? (object) $data->request_payload : json_decode($data->request_payload);
                $item    = FoodItem::find($data->entity_id);
                if ($item) {
                    $item->update(['is_active' => $payload->is_active ?? 1]);
                }
            }

            if ($data->module == 'liquor_item_delete') {
                $item = FoodItem::find($data->entity_id);
                if ($item) {
                    // Take the item's peg/cocktail servings down with it — see the
                    // same cascade in LiquorItemManageController::destroy().
                    LiquorServing::where('food_item_id', $item->id)->delete();
                    $item->delete();
                }
            }

            if ($data->module == 'beverage_item_create') {
                $payload = is_array($data->request_payload) ? (object) $data->request_payload : json_decode($data->request_payload);
                $item    = FoodItem::find($data->entity_id);
                if ($item) {
                    $item->update(['is_active' => $payload->is_active ?? 1]);
                }
            }

            if ($data->module == 'beverage_item_delete') {
                $item = FoodItem::find($data->entity_id);
                if ($item) {
                    $item->delete();
                }
            }

            if ($data->module == 'misc_price_update') {
                $payload  = is_array($data->request_payload) ? (object) $data->request_payload : json_decode($data->request_payload);
                $itemId   = $data->entity_id;
                $newPrice = $payload->new_price;

                DB::beginTransaction();

                $currentPrice = MiscItemPrice::where('misc_item_id', $itemId)
                                             ->where('is_active', 1)
                                             ->first();

                if ($currentPrice) {
                    $currentPrice->update([
                        'is_active'    => 0,
                        'effective_to' => now()
                    ]);
                }

                MiscItemPrice::create([
                    'misc_item_id'   => $itemId,
                    'price'          => $newPrice,
                    'effective_from' => now(),
                    'is_active'      => 1
                ]);

                DB::commit();
            }

            if ($data->module == 'misc_item_create') {
                $payload = is_array($data->request_payload) ? (object) $data->request_payload : json_decode($data->request_payload);
                $item    = MiscItem::find($data->entity_id);
                if ($item) {
                    $item->update(['is_active' => $payload->is_active ?? 1]);
                }
            }

            if ($data->module == 'misc_item_delete') {
                $item = MiscItem::find($data->entity_id);
                if ($item) {
                    $item->delete();
                }
            }

            if ($data->module == 'misc_item_update') {
                $payload = is_array($data->request_payload) ? (object) $data->request_payload : json_decode($data->request_payload);
                $item    = MiscItem::find($data->entity_id);
                if ($item) {
                    // Swap the image file only now that the edit is approved —
                    // the old one stayed live while this was pending.
                    if (!empty($payload->image) && $payload->image !== $item->image) {
                        if ($item->image && file_exists(public_path($item->image))) {
                            unlink(public_path($item->image));
                        }
                    }

                    $item->update([
                        'name'              => $payload->name,
                        'misc_category_id'  => $payload->misc_category_id,
                        'image'             => $payload->image,
                        'code'              => $payload->code,
                        'description'       => $payload->description ?? null,
                        'is_active'         => $payload->is_active,
                        'unit'              => $payload->unit ?? 'pcs',
                        'gst_percentage'    => $payload->gst_percentage,
                        'is_price_editable' => $payload->is_price_editable,
                    ]);
                }
            }

            if ($data->module == 'liquor_serving_create') {
                $serving = LiquorServing::find($data->entity_id);
                if ($serving) {
                    $serving->update(['is_active' => 1]);
                }
            }

            if ($data->module == 'liquor_serving_update') {
                $payload = is_array($data->request_payload) ? $data->request_payload : json_decode($data->request_payload, true);
                $serving = LiquorServing::find($data->entity_id);
                if ($serving && isset($payload['new'])) {
                    $new = $payload['new'];
                    $serving->update([
                        'name'                   => $new['name'],
                        'volume_ml'              => $new['volume_ml'],
                        'price'                  => $new['price'],
                        'secondary_food_item_id' => $new['secondary_food_item_id'] ?? null,
                        'secondary_quantity'     => $new['secondary_quantity'] ?? null,
                    ]);
                }
            }

            if ($data->module == 'liquor_serving_delete') {
                $serving = LiquorServing::find($data->entity_id);
                if ($serving) {
                    $serving->delete();
                }
            }

            if ($data->module == 'bar_stock_transfer') {
                $payload = is_array($data->request_payload) ? (object) $data->request_payload : json_decode($data->request_payload);

                DB::beginTransaction();

                $godownStock = FoodItemCurrentStock::where('warehouse_id', $payload->warehouse_id)
                    ->where('location_id', $payload->godown_location_id)
                    ->where('food_items_id', $payload->food_items_id)
                    ->first();

                if (!$godownStock || $godownStock->quantity < $payload->bottles) {
                    return response()->json([
                        'statusCode' => 422,
                        'message'    => 'Insufficient godown stock at time of approval.',
                    ]);
                }

                (new BarStockController)->executeTransfer(
                    $payload->warehouse_id,
                    $payload->godown_location_id,
                    $payload->bar_location_id,
                    $payload->food_items_id,
                    $payload->bottles,
                    $payload->bar_qty,
                    $godownStock,
                    !empty($payload->date) ? Carbon::parse($payload->date) : null
                );

                DB::commit();
            }

            if (in_array($data->module, ['stock_adjustment', 'bar_stock_adjustment'])) {
                $payload = is_array($data->request_payload) ? (object) $data->request_payload : json_decode($data->request_payload);

                DB::beginTransaction();

                $ledger = StockLedger::create([
                    'warehouse_id'   => $payload->warehouse_id,
                    'location_id'    => $payload->location_id,
                    'food_items_id'  => $payload->food_items_id,
                    'movement_type'  => $payload->movement_type,
                    'direction'      => $payload->direction,
                    'quantity'       => $payload->quantity,
                    'unit_price'     => isset($payload->unit_price) ? (float) $payload->unit_price : null,
                    'reference_type' => 'manual',
                ]);

                if (!empty($payload->date)) {
                    $entryDate = Carbon::parse($payload->date);
                    $ledger->created_at = $entryDate;
                    $ledger->updated_at = $entryDate;
                    $ledger->save();
                }

                $currentStock = FoodItemCurrentStock::where('warehouse_id', $payload->warehouse_id)
                    ->where('location_id', $payload->location_id)
                    ->where('food_items_id', $payload->food_items_id)
                    ->first();

                if ($payload->direction === 'in') {
                    if ($currentStock) {
                        $currentStock->increment('quantity', $payload->quantity);
                    } else {
                        FoodItemCurrentStock::create([
                            'warehouse_id'  => $payload->warehouse_id,
                            'location_id'   => $payload->location_id,
                            'food_items_id' => $payload->food_items_id,
                            'quantity'      => $payload->quantity,
                        ]);
                    }
                } else {
                    if ($currentStock) {
                        $currentStock->decrement('quantity', $payload->quantity);
                    }
                }

                DB::commit();
            }

            if ($data->module == 'add_on_purchase') {
                $payload = is_array($data->request_payload)
                    ? $data->request_payload
                    : json_decode($data->request_payload, true);

                $addonIds = $payload['member_addon_ids'] ?? [];
                if (!empty($addonIds)) {
                    MemberAddOn::whereIn('id', $addonIds)
                        ->update(['status' => 'active']);
                }
            }

            $data->update([
                'checker_user_id' => Auth::id(),
                'status' => 'approved',
                'approved_or_rejected_at' => now(),
            ]);


            // dd($data);

            return response()->json([
                'statusCode' => 200,
                'message' => 'Approval Successfull'
            ]);
        } catch (\Throwable $th) {
            return $th->getMessage();
        }
    }

    public function reject($id)
    {
        try {
            $clubId = club_id();

            $data = ActionApproval::with('membershipType')->find($id);
            $membershipType = $data->membershipType?->name ?? '';

            if ($data->status != "pending") {
                return response()->json([
                    'statusCode' => 403,
                    'message' => 'Rejection Cannot Be Possible'
                ]);
            }

            if ($data->maker_user_id === Auth::id()) {
                return response()->json([
                    'statusCode' => 403,
                    'message' => 'You cannot reject your own request.'
                ]);
            }

            if ($data->module == 'member_create') {
                DB::beginTransaction();

                $cardMappings = MemberCardMapping::where('member_id', $data->entity_id)->get();

                foreach ($cardMappings as $cardMapping) {
                    $card = Card::find($cardMapping->card_id);
                    $cardMapping->delete();

                    if ($card) {
                        $card->update(['is_assigned' => 0]);
                    }
                }

                $memberId = $data->entity_id;
                $member = Member::find($memberId);

                if ($member) {
                    $member->update([
                        'status'      => 'rejected'
                    ]);
                }

                MembershipPurchaseHistory::where('club_id', $clubId)
                                        ->where('member_id', $memberId)
                                        ->latest('id')
                                        ->delete();

                PaymentHistory::where('member_id', $memberId)->delete();

                MembershipFormDetail::where('member_id', $memberId)->delete();

                $wallet = Wallet::where('member_id', $memberId)->first();
                if ($wallet) {
                    $wallet->delete();
                }

                if ($member) {
                    $member->delete();
                }

                DB::commit();
            } elseif ($data->module == 'food_item_create') {
                // Item was created with is_active=0; on rejection just delete it
                $item = FoodItem::find($data->entity_id);
                if ($item) {
                    $item->delete();
                }
            } elseif ($data->module == 'food_item_update') {
                // No rollback needed — item was not changed while pending
            } elseif ($data->module == 'food_item_delete') {
                // No rollback needed — item was not deleted while pending
            } elseif ($data->module == 'offer') {
                $offer = Offer::find($data->entity_id);
                if ($offer) {
                    // create rejection → offer was never active, mark rejected
                    // update/delete rejection → offer was already active, revert to active
                    $revertStatus = $data->action_type === 'create' ? 'rejected' : 'active';
                    $offer->update(['status' => $revertStatus]);
                }
            } elseif ($data->module == 'liquor_item_create') {
                $item = FoodItem::find($data->entity_id);
                if ($item) {
                    $item->delete();
                }
            } elseif ($data->module == 'beverage_item_create') {
                $item = FoodItem::find($data->entity_id);
                if ($item) {
                    $item->delete();
                }
            } elseif ($data->module == 'misc_item_create') {
                $item = MiscItem::find($data->entity_id);
                if ($item) {
                    $item->delete();
                }
            }
            // misc_item_delete / misc_price_update / misc_item_update: no rollback
            // needed — nothing was mutated while pending
            elseif ($data->module == 'liquor_serving_create') {
                $serving = LiquorServing::find($data->entity_id);
                if ($serving) {
                    $serving->forceDelete();
                }
            } elseif ($data->module == 'plan_renewal') {
                $purchase = MembershipPurchaseHistory::find($data->entity_id);
                if ($purchase) {
                    $purchase->update(['status' => 'cancelled']);
                }
            }
            // liquor_serving_update / liquor_serving_delete: no rollback needed
            elseif ($data->module == 'member_edit') {
                $payloadJson = $data->request_payload;
                $payload = json_decode($payloadJson);

                if (isset($payload->swim_card_id) && $payload->swim_card_id) {
                    $this->releaseReservedCard((int) $payload->swim_card_id, (int) $data->entity_id, 'member');
                } elseif (isset($payload->card_id) && $payload->card_id) {
                    $this->releaseReservedCard((int) $payload->card_id, (int) $data->entity_id, 'member');
                }

                if (isset($payload->spouse_card_id) && $payload->spouse_card_id) {
                    $this->releaseReservedCard((int) $payload->spouse_card_id, (int) $data->entity_id, 'spouse');
                }
                // return $payload;
            }elseif ($data->module == 'locker_purchase') {
                $payloadJson = $data->request_payload;
                $payload = json_decode($payloadJson, true);

                $lockerId = $payload['locker_id'] ?? null;
                $lockerAllocationId = $payload['locker_allocation_id'] ?? null;
                $memberId = $data->entity_id;

                DB::beginTransaction();

                if ($lockerAllocationId) {
                    $allocation = LockerAllocation::where('id', $lockerAllocationId)
                        ->where('member_id', $memberId)
                        ->first();

                    if ($allocation) {
                        // Marked rejected so it never counts as a past locker for renewal pricing.
                        $allocation->update(['status' => 'rejected']);
                        $allocation->delete();
                    }
                }

                if ($lockerId) {
                    Locker::where('id', $lockerId)->update([
                        'status' => 'available'
                    ]);
                }

                // Locker purchases are billed at the counter now; only approvals created before
                // that change (no net_amount in payload) actually debited a club member's wallet.
                $billedAtCounter = isset($payload['net_amount'])
                    || ($membershipType && $membershipType === 'Swimming Membership');

                if ($billedAtCounter) {
                    if ($lockerAllocationId) {
                        PaymentHistory::where('locker_allocation_id', $lockerAllocationId)
                                        ->update(['payment_status' => 'refunded']);
                    }
                }
                else{
                    //REFUND in wallet for club members
                    // $refundAmount = LockerPrice::where('club_id', $clubId)->value('price') ?? 0;
                    $refundAmount = $payload['locker_price'];
                    $wallet = Wallet::where('member_id', $memberId)->lockForUpdate()->first();
                    if ($wallet) {
                        $wallet->increment('current_balance', $refundAmount);

                        WalletTransaction::create([
                            'wallet_id' => $wallet->id,
                            'member_id' => $memberId,
                            'amount'    => $refundAmount,
                            'direction' => 'credit',
                            'txn_type'  => 'refund',
                            'created_by' => auth()->id(),
                        ]);
                    }
                }

                DB::commit();
            } elseif ($data->module == 'add_on_purchase') {
                $payloadJson = $data->request_payload;
                $payload = json_decode($payloadJson, true);

                $addonIds = $payload['member_addon_ids'] ?? [];
                $refundAmount = (float) ($payload['total_price'] ?? 0);
                $memberId = $data->entity_id;

                DB::beginTransaction();

                if (!empty($addonIds)) {
                    MemberAddOn::whereIn('id', $addonIds)->delete();
                }

                if ($refundAmount > 0) {
                    $wallet = Wallet::where('member_id', $memberId)->lockForUpdate()->first();
                    if ($wallet) {
                        $wallet->increment('current_balance', $refundAmount);

                        WalletTransaction::create([
                            'wallet_id'  => $wallet->id,
                            'member_id'  => $memberId,
                            'amount'     => $refundAmount,
                            'direction'  => 'credit',
                            'txn_type'   => 'refund',
                            'created_by' => auth()->id(),
                        ]);
                    }
                }

                DB::commit();
            }
            // stock_adjustment: no rollback needed, stock was never added while pending

            $data->update([
                'status' => 'rejected',
                'checker_user_id' => Auth::id(),
                'approved_or_rejected_at' => now(),
            ]);


            // dd($data);

            return response()->json([
                'statusCode' => 200,
                'message' => 'Rejection Successfull'
            ]);
        } catch (\Throwable $th) {
            return $th->getMessage();
        }
    }


    // public function view($id)
    // {
    //     try {
    //         $clubId = club_id();

    //         $approval = ActionApproval::where('club_id', $clubId)
    //             ->find($id);

    //         $details = json_decode($approval->request_payload);

    //         return response()->json([
    //             'data' => $details,
    //             'statusCode' => 200,
    //             'message' => 'Approval Details Fetched successfully'
    //         ]);
    //     } catch (\Throwable $th) {
    //         return response()->json([
    //             'statusCode' => 500,
    //             'error' => $th->getMessage(),
    //         ]);
    //     }
    // }

    public function view($id)
    {
        try {
            $clubId = club_id();

            $approval = ActionApproval::where('club_id', $clubId)->find($id);

            $details = json_decode($approval->request_payload, true);

            // Locker part
            if ($approval->module == 'locker_purchase') {

                $locker = Locker::find($details['locker_id'] ?? null);
                $allocation = LockerAllocation::find($details['locker_allocation_id'] ?? null);

                return response()->json([
                    'statusCode' => 200,
                    'data' => [
                        'locker_name' => $locker->locker_number ?? 'N/A',
                        'start_date' => $allocation->start_date ?? null,
                        'end_date' => $allocation->end_date ?? null,
                        'locker_price' => $details['locker_price'] ?? 0,
                        'purchase_type' => $details['purchase_type'] ?? null,
                        'taxable_amount' => $details['taxable_amount'] ?? null,
                        'gst_percentage' => $details['gst_percentage'] ?? null,
                        'gst_amount' => $details['gst_amount'] ?? null,
                        'net_amount' => $details['net_amount'] ?? null,
                    ]
                ]);
            }
            elseif ($approval->module == 'add_on_purchase') {   // Add On Part

                $addonIds = $details['member_addon_ids'] ?? [];

                $addons = \App\Models\MemberAddOn::with('addon')
                    ->whereIn('id', $addonIds)
                    ->get();

                $addonData = $addons->map(function ($item) {
                    return [
                        'addon_name' => $item->addon->name ?? 'N/A',
                        'price' => $item->price,
                        'start_date' => $item->start_date,
                        'end_date' => $item->end_date,
                    ];
                });

                return response()->json([
                    'statusCode' => 200,
                    'data' => [
                        'addons' => $addonData,
                        'total_price' => $details['total_price'] ?? 0
                    ]
                ]);
            }
            else{

                // club/swimming
                return response()->json([
                    'data' => $details,
                    'statusCode' => 200,
                    'message' => 'Approval Details Fetched successfully'
                ]);
            }

        }

        catch (\Throwable $th) {
            return response()->json([
                'statusCode' => 500,
                'error' => $th->getMessage(),
            ]);
        }
    }


    public function liquorApprovalList()
    {
        try {
            $title      = 'Liquor Approval List';
            $page_title = 'Liquor Approval';
            $clubId     = club_id();

            $liquorApprovalData = ActionApproval::with(['operatorDetails', 'entity'])
                ->where('club_id', $clubId)
                ->whereIn('module', ['liquor_item_create', 'liquor_item_delete', 'liquor_price_update'])
                ->where('maker_user_id', '!=', Auth::id())
                ->where('status', 'pending')
                ->latest()
                ->get();

            return view('action_approval.liquor.list', compact('title', 'page_title', 'liquorApprovalData'));
        } catch (\Throwable $th) {
            return $th->getMessage();
        }
    }

    public function beverageApprovalList()
    {
        try {
            $title      = 'Beverage Approval List';
            $page_title = 'Beverage Approval';
            $clubId     = club_id();

            $beverageApprovalData = ActionApproval::with(['operatorDetails', 'entity'])
                ->where('club_id', $clubId)
                ->whereIn('module', ['beverage_item_create', 'beverage_item_delete', 'beverage_price_update'])
                ->where('maker_user_id', '!=', Auth::id())
                ->where('status', 'pending')
                ->latest()
                ->get();

            return view('action_approval.beverage.list', compact('title', 'page_title', 'beverageApprovalData'));
        } catch (\Throwable $th) {
            return $th->getMessage();
        }
    }

    public function miscApprovalList()
    {
        try {
            $title      = 'Misc Approval List';
            $page_title = 'Miscellaneous Approval';
            $clubId     = club_id();

            $miscApprovalData = ActionApproval::with(['operatorDetails', 'entity'])
                ->where('club_id', $clubId)
                ->whereIn('module', ['misc_item_create', 'misc_item_delete', 'misc_price_update', 'misc_item_update'])
                ->where('maker_user_id', '!=', Auth::id())
                ->where('status', 'pending')
                ->latest()
                ->get();

            return view('action_approval.misc.list', compact('title', 'page_title', 'miscApprovalData'));
        } catch (\Throwable $th) {
            return $th->getMessage();
        }
    }

    public function godownStockApprovalList()
    {
        try {
            $title      = 'Godown Stock Approval List';
            $page_title = 'Godown Stock Approval';
            $clubId     = club_id();

            $stockApprovalData = ActionApproval::with(['operatorDetails', 'entity'])
                ->where('club_id', $clubId)
                ->where('module', 'stock_adjustment')
                ->where('maker_user_id', '!=', Auth::id())
                ->where('status', 'pending')
                ->latest()
                ->get();

            return view('action_approval.godown_stock.list', compact('title', 'page_title', 'stockApprovalData'));
        } catch (\Throwable $th) {
            return $th->getMessage();
        }
    }

    public function barStockApprovalList()
    {
        try {
            $title      = 'Bar Stock Transfer Approval List';
            $page_title = 'Bar Stock Approval';
            $clubId     = club_id();

            $transferApprovalData = ActionApproval::with(['operatorDetails', 'entity'])
                ->where('club_id', $clubId)
                ->whereIn('module', ['bar_stock_transfer', 'bar_stock_adjustment'])
                ->where('maker_user_id', '!=', Auth::id())
                ->where('status', 'pending')
                ->latest()
                ->get();

            return view('action_approval.bar_stock.list', compact('title', 'page_title', 'transferApprovalData'));
        } catch (\Throwable $th) {
            return $th->getMessage();
        }
    }

    public function liquorServingApprovalList()
    {
        try {
            $title      = 'Liquor Menu Approval List';
            $page_title = 'Liquor Menu Approval';
            $clubId     = club_id();

            $approvalData = ActionApproval::with(['operatorDetails', 'entity'])
                ->where('club_id', $clubId)
                ->whereIn('module', ['liquor_serving_create', 'liquor_serving_update', 'liquor_serving_delete'])
                ->where('maker_user_id', '!=', Auth::id())
                ->where('status', 'pending')
                ->latest()
                ->get();

            return view('action_approval.liquor_serving.list', compact('title', 'page_title', 'approvalData'));
        } catch (\Throwable $th) {
            return $th->getMessage();
        }
    }

    public function allApprovalList()
    {
        try {

            $title = 'All Action Approval list';
            $page_title = 'All Action Approval Member';

            $clubId = club_id();

            $actionApprovalList = ActionApproval::with([
                    'operatorDetails',
                    'entity',
                    'membershipType:id,name',
                    'checker:id,name',
                ])
                ->where('club_id', $clubId)
                ->latest('id')
                ->get();

            // Eager load renewal-specific relations
            $actionApprovalList->each(function ($row) {
                if ($row->module === 'plan_renewal' && $row->entity) {
                    $row->entity->load('member:id,name', 'membershipPlanType:id,name');
                }
            });

            return view('all-action-approval-list', compact(
                'title',
                'page_title',
                'actionApprovalList',
            ));
        } catch (\Throwable $th) {
            return $th->getMessage();
        }
    }

    private function assignCardToMember(int $memberId, int $cardId, string $holderType, int $clubId): void
    {
        $mapping = MemberCardMapping::where('member_id', $memberId)
            ->where('holder_type', $holderType)
            ->first();

        if ($mapping && (int) $mapping->card_id === $cardId) {
            Card::where('club_id', $clubId)->where('id', $cardId)->update(['is_assigned' => 1]);
            return;
        }

        if ($mapping) {
            Card::where('club_id', $clubId)->where('id', $mapping->card_id)->update(['is_assigned' => 0]);
            $mapping->update(['card_id' => $cardId]);
        } else {
            MemberCardMapping::create([
                'card_id'     => $cardId,
                'member_id'   => $memberId,
                'holder_type' => $holderType,
            ]);
        }

        Card::where('club_id', $clubId)->where('id', $cardId)->update(['is_assigned' => 1]);
    }

    private function releaseReservedCard(int $cardId, int $memberId, string $holderType): void
    {
        $mapping = MemberCardMapping::where('card_id', $cardId)->first();

        if ($mapping && (int) $mapping->member_id === $memberId && $mapping->holder_type === $holderType) {
            return;
        }

        Card::where('id', $cardId)->update(['is_assigned' => 0]);
    }
}
