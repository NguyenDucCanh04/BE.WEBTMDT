<?php

namespace App\Http\Controllers;

use App\Mail\MasterMail;
use App\Models\DonHang;
use App\Models\GiaoDich;
use App\Models\KhachHang;
use Carbon\Carbon;
use GuzzleHttp\Client;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Exception;

class GiaoDichController extends Controller
{
    public function index()
    {
        try {
            $payload = [
                "USERNAME"   => "0867464812",
                "PASSWORD"   => "@Canh160704",
                "DAY_BEGIN"  => Carbon::today()->format('d/m/Y'),
                "DAY_END"    => Carbon::today()->format('d/m/Y'),
                "NUMBER_MB"  => "0867464812"
            ];

            $client = new Client();
            $response = $client->post("http://103.173.254.8:2603/mb", [
                'json' => $payload,
                'timeout' => 15, // tránh treo request
            ]);

            $data = json_decode($response->getBody(), true)['data'] ?? [];

            foreach ($data as $value) {
                if ($value['creditAmount'] > 0) {
                    $check = GiaoDich::where('pos', $value['pos'])->first();

                    if (!$check) {
                        $id_don_hang = $this->convertToId($value['description']);

                        if ($id_don_hang == 0) {
                            continue; // bỏ qua nếu không lấy được ID
                        }

                        $donHang = DonHang::find($id_don_hang);

                        if ($donHang) {
                            // Lưu giao dịch
                            GiaoDich::create([
                                'creditAmount' => $value['creditAmount'],
                                'description'  => $value['description'],
                                'pos'          => $value['pos'],
                                'id_don_hang'  => $id_don_hang,
                            ]);

                            $khachHang = KhachHang::find($donHang->id_khach_hang);

                            if (!$khachHang) continue;

                            $x = [
                                'ho_ten'               => $khachHang->ho_va_ten,
                                'id_don_hang'          => $id_don_hang,
                                'so_tien_chuyen_khoan' => $value['creditAmount'],
                            ];

                            if ($value['creditAmount'] >= $donHang->so_tien_thanh_toan) {
                                // đủ hoặc dư
                                $donHang->is_thanh_toan = true;
                                $donHang->save();

                                Mail::to($khachHang->email)
                                    ->send(new MasterMail('Xác Nhận Thanh Toán', 'mail_thanh_toan', $x));
                            } else {
                                // thiếu
                                $x['so_tien_can_thanh_toan'] = $donHang->so_tien_thanh_toan;
                                $x['tien_thieu'] = $donHang->so_tien_thanh_toan - $value['creditAmount'];

                                Mail::to($khachHang->email)
                                    ->send(new MasterMail('Thanh Toán Nhưng Thiếu', 'mail_thieu_tien', $x));
                            }
                        }
                    }
                }
            }

            return response()->json([
                'status' => true,
                'message' => 'Xử lý giao dịch thành công',
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status' => false,
                'message' => 'Lỗi: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function convertToId($input)
    {
        preg_match('/DZ(\d+)/', $input, $matches);
        return $matches[1] ?? 0;
    }
}
