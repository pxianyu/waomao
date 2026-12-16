/**
 * API 接口类型定义模块
 *
 * 提供所有后端接口的类型定义
 *
 * ## 主要功能
 *
 * - 通用类型（分页参数、响应结构等）
 * - 认证类型（登录、用户信息等）
 * - 系统管理类型（用户、角色等）
 * - 全局命名空间声明
 *
 * ## 使用场景
 *
 * - API 请求参数类型约束
 * - API 响应数据类型定义
 * - 接口文档类型同步
 *
 * ## 注意事项
 *
 * - 在 .vue 文件使用需要在 eslint.config.mjs 中配置 globals: { Api: 'readonly' }
 * - 使用全局命名空间，无需导入即可使用
 *
 * ## 使用方式
 *
 * ```typescript
 * const params: Api.Auth.LoginParams = { username: 'admin', password: '123456' }
 * const response: Api.Auth.UserInfo = await fetchUserInfo()
 * ```
 *
 * @module types/api/api
 * @author Art Design Pro Team
 */

declare namespace Api {
  /** 通用类型 */
  namespace Common {
    /** 分页参数 */
    interface PaginationParams {
      /** 当前页码 */
      current: number
      /** 每页条数 */
      size: number
      /** 总条数 */
      total: number
    }

    /** 通用搜索参数 */
    type CommonSearchParams = Pick<PaginationParams, 'current' | 'size'>

    /** 分页响应基础结构 */
    interface PaginatedResponse<T = any> {
      records: T[]
      current: number
      size: number
      total: number
    }

    /** 带页面级汇总等扩展字段的分页响应 */
    type PaginatedResponseWith<
      T = any,
      Extra extends object = Record<string, never>
    > = PaginatedResponse<T> & Extra

    /** 启用状态 */
    type EnableStatus = '1' | '2'
  }

  /** 认证类型 */
  namespace Auth {
    /** 登录参数 */
    interface LoginParams {
      username: string
      password: string
    }

    /** 注册参数 */
    interface RegisterParams {
      tenantName: string
      username: string
      password: string
      contactName?: string
      contactMobile?: string
      contactEmail?: string
    }

    /** 注册响应 */
    interface RegisterResponse {
      tenant: {
        id: number
        name: string
        code: string
        packageId: number
        packageName: string
        packageExpiredAt: string
      }
      user: {
        id: number
        username: string
      }
    }

    /** 登录响应 */
    interface LoginResponse {
      accessToken: string
      refreshToken: string
      expiresAt: number
      identityType: IdentityType
      defaultRoute?: string
      user: UserInfo
    }

    type IdentityType =
      | 'platform_admin'
      | 'tenant_user'
      | 'merchant_user'
      | 'merchant_impersonation'

    /** 用户信息 */
    interface UserInfo {
      roles: string[]
      permissions: string[]
      userId: number
      userName: string
      username: string
      nickname: string
      merchantId: number
      tenantId?: number
      identityType?: IdentityType
      platformAdminId?: number
      defaultRoute?: string
      afterSalesEnabled?: boolean
      afterSalesVisible?: boolean
      email: string
      avatar?: string
    }
  }

  /** 系统管理类型 */
  namespace SystemManage {
    /** 系统设置 */
    interface SystemSettings {
      [key: string]: string
      company_name: string
      system_name: string
      fuzerenname: string
      bumentel: string
      ename: string
      lianxiren: string
      tel: string
      fax: string
      email: string
      address: string
      eaddress: string
      website: string
      beizhu: string
      logo: string
      custom_wenben: string
      custom_wenben1: string
      custom_width: string
      product_wenben: string
      product_wenben1: string
      product_width: string
      gongyingshang_wenben: string
      gongyingshang_wenben1: string
      gongyingshang_width: string
      baojiadan_wenben: string
      baojiadan_wenben1: string
      baojiadan_width: string
      yangpindan_wenben: string
      yangpindan_wenben1: string
      yangpindan_width: string
      xiaoshoudingdan_wenben: string
      xiaoshoudingdan_wenben1: string
      xiaoshoudingdan_width: string
      caigoudingdan_wenben: string
      caigoudingdan_wenben1: string
      caigoudingdan_width: string
      chuyundan_wenben: string
      chuyundan_wenben1: string
      chuyundan_width: string
      pandiandan_wenben: string
      pandiandan_wenben1: string
      pandiandan_width: string
      chukudan_wenben: string
      chukudan_wenben1: string
      chukudan_width: string
      rukudan_wenben: string
      rukudan_wenben1: string
      rukudan_width: string
    }

    /** 保存系统设置参数 */
    type SaveSystemSettingsParams = Partial<SystemSettings>

    /** 组织机构列表 */
    type DepartmentList = Api.Common.PaginatedResponse<DepartmentListItem>

    /** 组织机构列表项 */
    interface DepartmentListItem {
      id: number
      create_time: string
      update_time: string
      create_user: string
      update_user: string
      title: string
      pid: number
      pbumen_name: string | null
      fuzerenname: string
      tel: string
      type: string
      beizhu: string
    }

    /** 组织机构搜索参数 */
    type DepartmentSearchParams = Partial<
      Api.Common.CommonSearchParams & {
        page: number
        limit: number
        all: number
      }
    >

    /** 组织机构表单 */
    interface DepartmentForm {
      id: number
      name: string
      sid: number
      type: string
      fuzerenname: string
      tel: string
      beizhu: string
    }

    /** 组织机构选项 */
    interface DepartmentOption {
      id: number
      name: string
      parentId: number
    }

    interface DepartmentOptions {
      departments: DepartmentOption[]
    }

    /** 保存组织机构参数 */
    type SaveDepartmentParams = DepartmentForm

    /** 用户列表 */
    type UserList = Api.Common.PaginatedResponse<UserListItem>

    /** 用户列表项 */
    interface UserListItem {
      id: number
      head: string
      username: string
      name: string
      tel: string
      email: string
      bumen_id: string
      juese_id: string
      beizhu: string
      flg: string
      protectedUser?: boolean
      create_user: string
      update_user: string
      create_time: string
      update_time: string
      userName?: string
      nickName?: string
      userGender?: string
      userPhone?: string
      userEmail?: string
      userRoles?: string[]
      avatar?: string
      status?: string
      createTime?: string
      department?: string
      score?: number
    }

    /** 用户搜索参数 */
    type UserSearchParams = Partial<
      Pick<UserListItem, 'id' | 'username' | 'name'> &
        Api.Common.CommonSearchParams & {
          page: number
          limit: number
          userName: string
          userGender: string
          userPhone: string
          userEmail: string
          status: string
          phone: string
          department: string
          daterange: string[]
        }
    >

    /** 用户表单 */
    interface UserForm {
      id: number
      head: string
      username: string
      password: string
      qpassword: string
      name: string
      tel: string
      email: string
      bumen_id: number
      juese_id: number
      beizhu: string
      flg: string
      protectedUser?: boolean
    }

    /** 用户选项 */
    interface UserOption {
      id: number
      name: string
      parentId?: number
    }

    interface UserOptions {
      departments: UserOption[]
      roles: UserOption[]
    }

    /** 保存用户参数 */
    interface SaveUserParams {
      id: number
      head: string
      username: string
      password: string
      qpassword: string
      name: string
      tel: string
      email: string
      bumen_id: number
      juese_id: number
      beizhu: string
      enabled: boolean
    }

    /** 用户登录日志 */
    type UserLogList = Api.Common.PaginatedResponse<UserLogItem>

    interface UserLogItem {
      id: number
      username: string
      name: string
      login_time: string
      login_ip: string
    }

    type UserLogSearchParams = Partial<
      Api.Common.CommonSearchParams & {
        page: number
        limit: number
        userId: number
      }
    >

    /** 角色列表 */
    type RoleList = Api.Common.PaginatedResponse<RoleListItem>

    /** 角色列表项 */
    interface RoleListItem {
      roleId: number
      roleName: string
      roleCode: string
      description: string
      dataScope: 'SELF' | 'DEPT' | 'DEPT_AND_CHILD' | 'ALL'
      enabled: boolean
      protectedRole?: boolean
      createTime: string
    }

    /** 角色搜索参数 */
    type RoleSearchParams = Partial<
      Pick<RoleListItem, 'roleId' | 'roleName' | 'roleCode' | 'description' | 'enabled'> &
        Api.Common.CommonSearchParams & {
          page: number
          limit: number
          startTime: string | null
          endTime: string | null
        }
    >

    /** 保存角色参数 */
    type SaveRoleParams = Pick<
      RoleListItem,
      'roleId' | 'roleName' | 'roleCode' | 'description' | 'enabled'
    >

    /** 角色权限响应 */
    interface RolePermissionResponse {
      preview?: Array<{
        meta: { title: string }
        children: Array<{ name: string; meta: { title: string } }>
      }>
      roleId: number
      permissions: string[]
    }

    /** 保存角色权限参数 */
    interface SaveRolePermissionParams {
      roleId: number
      permissions: string[]
    }

    interface PermissionAction {
      title: string
      authMark: string
      pageAuthMark: string
      actionAuthMark: string
    }

    interface PermissionPage {
      title: string
      authMark: string
      routeName: string
      path: string
    }

    interface PermissionPayload {
      menus: import('@/types/router').AppRouteRecord[]
      pages: PermissionPage[]
      actions: PermissionAction[]
      permissions: string[]
    }
  }
}
